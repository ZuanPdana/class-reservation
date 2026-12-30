<?php

use App\Models\AccessGrant;
use App\Models\Device;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomPairing;
use App\Models\User;
use App\Services\DeviceTelemetry;
use Database\Seeders\DemoDashboardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta('2026-01-12 10:00'));
});

test('Pengelola and Penyewa are forbidden from every Admin route', function (string $role) {
    $user = User::factory()->create(['role' => $role]);
    $ids = [
        'reservation' => Reservation::factory()->create()->id,
        'user' => User::factory()->create()->id,
        'manager' => User::factory()->create(['role' => 'Pengelola'])->id,
        'device' => Device::factory()->create()->id,
        'report' => Report::factory()->create()->id,
        'notification' => 'none',
    ];

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'admin.')) {
            continue;
        }

        $url = route($route->getName(), array_intersect_key($ids, array_flip($route->parameterNames())));
        $response = $this->actingAs($user)->call($route->methods()[0], $url);

        expect($response->status())->toBe(403, $route->getName());
    }
})->with(['Pengelola', 'Penyewa']);

test('provisioning requires paired device credentials and a matching fresh heartbeat', function () {
    config(['emqx.host' => 'broker.example.org', 'emqx.port' => 8883, 'emqx.scheme' => 'tls', 'emqx.password' => 'backend-only']);
    $this->actingAs(User::factory()->create(['role' => 'Admin', 'is_active' => true]));
    $device = Device::factory()->online()->create(['mqtt_password_encrypted' => 'device-only']);
    $url = route('admin.devices.provision', $device);
    $this->postJson($url)->assertStatus(409);
    $room = Room::factory()->create();
    RoomPairing::create(['device_id' => $device->id, 'room_id' => $room->id, 'pairing_revision' => 3, 'paired_at' => now()]);
    $this->get(route('admin.devices.show', $device))->assertOk()->assertSee('Apply Configuration')->assertDontSee('device-only');
    $this->postJson($url)->assertOk()->assertJsonPath('username', $device->mqtt_username)
        ->assertJsonPath('mqtt_password', 'device-only')->assertJsonPath('room_id', $room->id)
        ->assertJsonPath('revision', 3)->assertDontSee('backend-only')->assertHeader('Cache-Control', 'no-store, private');
    $headers = ['X-Provisioning-Id' => str_repeat('a', 32)];
    $this->getJson($url, $headers)->assertJsonPath('online', false);
    app(DeviceTelemetry::class)->presence($device->device_id, [
        'state' => 'online', 'client_id' => $device->mqtt_client_id, 'provisioning' => $headers['X-Provisioning-Id'],
        'room_id' => $room->id, 'pairing_revision' => 3, 'heartbeat_at' => now()->toIso8601String(),
    ]);
    $this->getJson($url, $headers)->assertJsonPath('online', true);
    $this->getJson($url, ['X-Provisioning-Id' => str_repeat('b', 32)])->assertJsonPath('online', false);
    $this->travel(91)->seconds();
    $this->getJson($url, $headers)->assertJsonPath('online', false);
    config(['emqx.scheme' => 'tcp']);
    $this->postJson($url)->assertStatus(409);
});

test('firmware download restricts files and requires secure transport', function () {
    $device = Device::factory()->create();
    $this->actingAs(User::factory()->create(['role' => 'Admin', 'is_active' => true]));
    $url = route('admin.devices.firmware', $device);
    $this->getJson($url)->assertOk()->assertJsonCount(4)->assertJsonPath('3.address', 65536);
    $this->get($url.'?file=firmware.bin')->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
    $this->get($url.'?file=../.env')->assertNotFound();
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.10'])->get($url)->assertForbidden();
});

test('a guest is sent to sign in', function () {
    $this->get(route('admin.devices.index'))->assertRedirect(route('login'));
});

test('every Admin page renders Indonesian content without exposing tenant codes', function () {
    $this->seed();
    $this->seed(DemoDashboardSeeder::class);
    $admin = User::query()->where('role', 'Admin')->firstOrFail();
    $reservation = Reservation::query()->firstOrFail();
    $secret = AccessGrant::query()->where('reservation_id', $reservation->id)->firstOrFail()->totp_secret_encrypted;
    $pages = [
        route('dashboard'), route('admin.schedule.index'), route('admin.reservations.index'),
        route('admin.reservations.show', $reservation), route('admin.reservations.panel', $reservation),
        route('admin.reservations.create'),
        route('admin.reservations.slot', ['penyewa' => $reservation->owner_id]),
        route('admin.users.index'), route('admin.users.create'), route('admin.users.edit', $reservation->owner_id),
        route('admin.users.deactivation', $reservation->owner_id),
        route('admin.scopes.index'), route('admin.scopes.edit', User::query()->where('role', 'Pengelola')->value('id')),
        route('admin.reports.index'), route('admin.reports.show', Report::query()->addressedToAdmin()->value('id')),
        route('admin.devices.index'), route('admin.devices.show', Device::query()->value('id')),
        route('admin.emqx.show'), route('admin.activity.index'), route('admin.notifications.index'), route('profile.edit'),
    ];

    foreach ($pages as $page) {
        $content = $this->actingAs($admin)->get($page)->assertOk()->getContent();

        expect($content)->not->toContain($secret)
            ->not->toContain('Kode Putar')
            ->not->toContain('validation.');
    }

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSeeInOrder(['Dasbor Admin', 'Senin, 12 Januari 2026', 'Buat Reservasi'])
        ->assertSee(['Jadwal Ruang', 'Perlu Ditangani', 'Tren Reservasi', 'Aktivitas Terbaru', 'Sekarang 10.00']);
    $this->actingAs($admin)->get(route('reservations.show', $reservation))
        ->assertRedirect(route('admin.reservations.show', $reservation));
    $this->actingAs($admin)->getJson(route('admin.dashboard.data'))
        ->assertOk()
        ->assertJsonStructure(['refreshedAt', 'regions' => ['metrics', 'schedule', 'queue', 'trend', 'activity'], 'badges' => ['reports', 'notifications']])
        ->assertDontSee($secret);
});

test('search groups matches by entity', function () {
    [$tenant, $room] = bookableRoom(['name' => 'Ruang Anggrek', 'code' => 'AGR-1']);
    $tenant->update(['name' => 'Anggraini']);
    Device::factory()->create(['device_id' => 'ESP-ANG', 'name' => 'Kunci Anggrek']);

    $this->actingAs(adminUser())
        ->getJson(route('admin.search', ['q' => 'angg']))
        ->assertOk()
        ->assertJsonPath('groups.0.title', 'Pengguna')
        ->assertJsonPath('groups.1.title', 'Ruangan')
        ->assertJsonPath('groups.2.items.0.label', 'ESP-ANG');
});
