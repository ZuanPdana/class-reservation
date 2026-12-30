<?php

use App\Contracts\MqttTransport;
use App\Models\AccessCommand;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\EmqxConfig;
use App\Models\Report;
use App\Models\Room;
use App\Models\RoomPairing;
use App\Models\User;
use App\Notifications\ReportUpdated;
use App\Services\BrokerSettings;
use App\Services\DeviceTelemetry;
use App\Services\FakeMqttTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta('2026-01-12 10:00'));
});

function pendingCommand(Room $room, Device $device): AccessCommand
{
    return AccessCommand::create([
        'command_id' => (string) Str::uuid(), 'room_id' => $room->id, 'device_id' => $device->id,
        'action' => 'unlock', 'status' => 'waiting', 'issued_at' => now(), 'expires_at' => now()->addSeconds(5),
    ]);
}

test('admin deletion detaches the device, clears credentials and preserves command history', function () {
    $device = Device::factory()->online()->create(['mqtt_password_encrypted' => 'device-secret']);
    $room = Room::factory()->create();
    $pair = RoomPairing::create(['room_id' => $room->id, 'device_id' => $device->id, 'paired_at' => now()]);
    $command = pendingCommand($room, $device);
    $admin = adminUser();
    $this->actingAs($admin);
    $this->get(route('admin.devices.index'))->assertSee('Hapus perangkat '.$device->device_id);
    $this->get(route('admin.devices.show', $device))->assertSee('Hapus perangkat '.$device->device_id);
    $this->delete(route('admin.devices.destroy', $device))->assertRedirect(route('admin.devices.index'))->assertSessionHas('sukses');

    $this->assertSoftDeleted($device);
    $this->assertDatabaseHas('devices', ['id' => $device->id, 'is_active' => false, 'mqtt_password_encrypted' => null]);
    expect($pair->fresh()->unpaired_at)->not->toBeNull();
    expect($command->refresh()->status)->toBe('invalidated');
    expect($command->device->id)->toBe($device->id);
    $this->assertDatabaseHas('activity_logs', ['actor_id' => $admin->id, 'action' => 'device.deleted', 'target_id' => $device->id]);
    $this->get(route('admin.devices.index'))->assertOk()->assertDontSee(route('admin.devices.show', $device));
    $this->get(route('admin.devices.show', $device))->assertNotFound();
    $this->postJson(route('admin.devices.provision', $device))->assertNotFound();
});

test('only admins can delete inactive devices', function () {
    $device = Device::factory()->create(['is_active' => false]);
    $url = route('admin.devices.destroy', $device);
    foreach (['Pengelola', 'Penyewa'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->delete($url)->assertForbidden();
    }
    $this->assertNotSoftDeleted($device);
    $this->actingAs(adminUser())->delete($url)->assertSessionHas('sukses');
    $this->assertSoftDeleted($device);
});

test('moving a device is confirmed, keeps one active pairing each and keeps history', function () {
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);
    [$oldRoom, $newRoom] = Room::factory()->count(2)->create();
    [$device, $occupant] = Device::factory()->count(2)->create();
    RoomPairing::create(['room_id' => $oldRoom->id, 'device_id' => $device->id, 'paired_at' => now()->subDay()]);
    RoomPairing::create(['room_id' => $newRoom->id, 'device_id' => $occupant->id, 'paired_at' => now()->subDay()]);
    $command = pendingCommand($oldRoom, $device);
    $admin = adminUser();

    $this->actingAs($admin)->post(route('admin.devices.pair', $device), ['room_id' => $newRoom->id])
        ->assertRedirect(route('admin.devices.show', [$device, 'ruang' => $newRoom->id]));
    $this->get(route('admin.devices.show', [$device, 'ruang' => $newRoom->id]))->assertSee('1 perintah tertunda akan dibatalkan');
    expect(RoomPairing::whereNull('unpaired_at')->count())->toBe(2);

    $this->post(route('admin.devices.pair', $device), ['room_id' => $newRoom->id, 'konfirmasi' => '1'])->assertSessionHas('sukses');

    expect(RoomPairing::whereNull('unpaired_at')->get(['room_id', 'device_id'])->toArray())->toBe([['room_id' => $newRoom->id, 'device_id' => $device->id]])
        ->and(RoomPairing::count())->toBe(3)
        ->and($command->fresh()->status)->toBe('invalidated')
        ->and($transport->published)->toBe([]);
});

test('generating twice and downloading repeated EMQX exports preserves the password until rotation', function () {
    $device = Device::factory()->create();
    $this->actingAs(adminUser());
    $show = route('admin.devices.show', $device);
    $generate = route('admin.devices.credential.generate', $device);
    $csv = route('admin.devices.credential.csv', $device);
    $this->get($show)->assertSee('Generate Kredensial')->assertDontSee('Rotasi Kredensial');
    $this->post($csv)->assertSessionHas('peringatan');
    $this->post($generate)->assertSessionHas('sukses');
    $password = $device->refresh()->mqtt_password_encrypted;
    expect($password)->toHaveLength(32);
    $this->get($show)->assertSee('Unduh CSV EMQX')->assertSee('Rotasi Kredensial')->assertDontSee($password);
    $this->post($generate)->assertSessionHas('peringatan');
    $expected = "username,password\r\n{$device->mqtt_username},{$password}\r\n";
    foreach (range(1, 2) as $attempt) {
        $response = $this->post($csv)->assertDownload('emqx-'.$device->device_id.'.csv')
            ->assertHeader('Cache-Control', 'no-store, private');
        expect($response->streamedContent())->toBe($expected);
    }
    expect($device->refresh()->mqtt_password_encrypted)->toBe($password);
    $this->post(route('admin.devices.credential', $device))->assertDownload();
    $next = $device->refresh()->mqtt_password_encrypted;
    expect($next)->not->toBe($password);
    expect($this->post($csv)->streamedContent())->toContain($next)->not->toContain($password);
    expect(ActivityLog::all()->toJson())->not->toContain($password)->not->toContain($next);
    $device->update(['is_active' => false]);
    $this->post($csv)->assertForbidden();
    $this->post($generate)->assertForbidden();
});

test('a rotated credential is downloaded and never shown on the device page or logged', function () {
    $device = Device::factory()->create();
    $admin = adminUser();

    $response = $this->actingAs($admin)->post(route('admin.devices.credential', $device));

    $response->assertDownload('kredensial-'.$device->device_id.'.txt');
    preg_match('/mqtt_password=(\S+)/', $response->streamedContent(), $match);
    expect($device->fresh()->mqtt_password_encrypted)->toBe($match[1])
        ->and($this->get(route('admin.devices.show', $device))->getContent())->not->toContain($match[1])
        ->and(ActivityLog::all()->toJson())->not->toContain($match[1]);
});

test('a failed broker save keeps the working settings and hides the secret', function () {
    $config = EmqxConfig::create(['host' => 'lama.example.com', 'port' => 8883, 'scheme' => 'tls', 'backend_password_encrypted' => 'sandi-lama', 'status' => 'Siap']);
    $transport = new class extends FakeMqttTransport
    {
        public function testConnection(?BrokerSettings $settings = null): bool
        {
            throw new ConnectingToBrokerFailedException(ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_INVALID_CREDENTIALS, 'rahasia internal');
        }
    };
    $this->app->instance(MqttTransport::class, $transport);
    $admin = adminUser();

    $this->actingAs($admin)->post(route('admin.emqx.save'), [
        'host' => 'baru.example.com', 'port' => 8883, 'scheme' => 'tls', 'backend_password' => 'sandi-baru',
    ])->assertSessionHas('peringatan', 'Konfigurasi tidak disimpan. Broker menolak nama pengguna atau kata sandi. Periksa kredensial backend, lalu coba lagi. Pengaturan yang berlaku tidak berubah.')
        ->assertSessionMissing('_old_input.backend_password');

    expect($config->fresh())->host->toBe('lama.example.com')
        ->backend_password_encrypted->toBe('sandi-lama')
        ->status->toBe('Siap')
        ->and($transport->published)->toBe([])
        ->and(ActivityLog::all()->toJson())->not->toContain('sandi-baru')->not->toContain('rahasia internal');
});

test('saving with an empty password keeps it and never renders it', function () {
    EmqxConfig::create(['host' => 'lama.example.com', 'port' => 8883, 'scheme' => 'tls', 'backend_password_encrypted' => 'sandi-lama']);
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);

    $this->actingAs(adminUser())->post(route('admin.emqx.save'), ['host' => 'baru.example.com', 'port' => 8883, 'scheme' => 'tls'])
        ->assertRedirect(route('admin.emqx.show'));

    expect(EmqxConfig::sole()->backend_password_encrypted)->toBe('sandi-lama')
        ->and($transport->tested[0]->password)->toBe('sandi-lama');
    $this->get(route('admin.emqx.show'))->assertSee('baru.example.com')->assertDontSee('sandi-lama');
});

test('broker endpoints outside the permitted ports and hosts are refused', function (array $input, string $field) {
    $this->actingAs(adminUser())
        ->post(route('admin.emqx.test'), ['host' => 'broker.example.com', 'port' => 8883, 'scheme' => 'tls', ...$input])
        ->assertSessionHasErrors($field);
})->with([
    'port' => [['port' => 22], 'port'],
    'metadata address' => [['host' => '169.254.169.254'], 'host'],
    'URL as host' => [['host' => 'http://broker.example.com/'], 'host'],
    'invalid CA' => [['ca_certificate' => 'bukan sertifikat'], 'ca_certificate'],
]);

test('repeated offline events keep a single unread alert', function () {
    $admin = adminUser();
    $device = Device::factory()->online()->create();
    $telemetry = app(DeviceTelemetry::class);

    foreach (['offline', 'offline', 'online', 'offline'] as $state) {
        $telemetry->presence($device->device_id, ['state' => $state]);
        $this->travel(1)->seconds();
    }

    expect($admin->unreadNotifications()->count())->toBe(1)
        ->and($device->fresh()->status)->toBe('offline');
});

test('reports addressed to a Pengelola stay out of reach', function () {
    $manager = User::factory()->create(['role' => 'Pengelola']);
    $report = Report::factory()->create(['recipient_id' => $manager->id, 'subject' => 'Rahasia pengelola']);

    $this->actingAs(adminUser())->get(route('admin.reports.index'))->assertDontSee('Rahasia pengelola');
    $this->get(route('admin.reports.show', $report))->assertNotFound();
    $this->post(route('admin.reports.reply', $report), ['body' => 'x', 'status' => 'Selesai'])->assertNotFound();
});

test('replying keeps the conversation and notifies the reporter', function () {
    Notification::fake();
    $report = Report::factory()->create();

    $this->actingAs(adminUser())
        ->post(route('admin.reports.reply', $report), ['body' => 'Sedang kami cek.', 'status' => 'Diproses'])
        ->assertSessionHas('sukses');

    expect($report->fresh()->status)->toBe('Diproses')
        ->and($report->messages()->pluck('body')->all())->toBe(['Sedang kami cek.']);
    Notification::assertSentTo($report->submitter, ReportUpdated::class);
});

test('reading a report notification leaves the report open', function () {
    $admin = adminUser();
    $report = Report::factory()->create();
    $notification = $admin->unreadNotifications()->sole();

    $this->actingAs($admin)->post(route('admin.notifications.read', $notification->id))
        ->assertRedirect(route('admin.reports.show', $report, false));

    expect($admin->unreadNotifications()->count())->toBe(0)
        ->and($report->fresh()->status)->toBe('Baru');
});
