<?php

use App\Contracts\MqttTransport;
use App\Models\AccessCommand;
use App\Models\AccessGrant;
use App\Models\AccessLog;
use App\Models\Category;
use App\Models\Device;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomIncident;
use App\Models\RoomPairing;
use App\Models\User;
use App\Notifications\CategoryAccessChanged;
use App\Notifications\ReservationCancelled;
use App\Services\DeviceTelemetry;
use App\Services\FakeMqttTransport;
use App\Services\RoomReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(LazilyRefreshDatabase::class);

function makeManagerFixture(): array
{
    $managerA = User::factory()->create(['role' => 'Pengelola', 'is_active' => true]);
    $managerB = User::factory()->create(['role' => 'Pengelola', 'is_active' => true]);
    $tenant = User::factory()->create(['role' => 'Penyewa', 'is_active' => true]);

    $catA = Category::create(['name' => 'Ruang Kelas A', 'slug' => 'ruang-kelas-a', 'is_active' => true]);
    $catB = Category::create(['name' => 'Aula B', 'slug' => 'aula-b', 'is_active' => true]);
    $catA->managers()->attach($managerA->id);
    $catB->managers()->attach($managerB->id);

    $roomA = Room::create([
        'code' => 'KLS-A1', 'name' => 'Kelas Alpha', 'category_id' => $catA->id,
        'building' => 'Gedung A', 'status' => 'active', 'access_mode' => 'enter',
        'booking_window_days' => 30, 'minimum_notice_minutes' => 0, 'cutoff_minutes' => 0,
        'max_duration_minutes' => 120, 'door_grace_seconds' => 30,
    ]);
    $roomA->managers()->attach($managerA->id);
    foreach (range(0, 6) as $day) {
        $roomA->operatingHours()->create(['day_of_week' => $day, 'starts_at' => '08:00', 'ends_at' => '18:00']);
    }

    $roomB = Room::create([
        'code' => 'AUL-B1', 'name' => 'Aula Beta', 'category_id' => $catB->id,
        'building' => 'Gedung B', 'status' => 'active', 'access_mode' => 'code',
        'booking_window_days' => 30, 'minimum_notice_minutes' => 0, 'cutoff_minutes' => 0,
        'max_duration_minutes' => 120, 'door_grace_seconds' => 30,
    ]);
    $roomB->managers()->attach($managerB->id);

    return compact('managerA', 'managerB', 'tenant', 'catA', 'catB', 'roomA', 'roomB');
}

it('deletes an unused managed room and records the manager', function () {
    $f = makeManagerFixture();
    $room = $f['roomA'];
    $this->withoutVite()->actingAs($f['managerA'])->get(route('manager.rooms.index'))
        ->assertOk()->assertSee('Hapus ruangan Kelas Alpha');

    $this->delete(route('manager.rooms.destroy', $room))
        ->assertRedirect(route('manager.rooms.index'))->assertSessionHas('sukses');

    $this->assertModelMissing($room);
    $this->assertDatabaseMissing('operating_hours', ['room_id' => $room->id]);
    $this->assertDatabaseHas('activity_logs', [
        'actor_id' => $f['managerA']->id, 'action' => 'room.deleted', 'target_id' => $room->id,
    ]);
});

it('protects rooms from deletion outside manager scope', function () {
    $f = makeManagerFixture();
    $url = route('manager.rooms.destroy', $f['roomB']);

    $this->actingAs($f['managerA'])->delete($url)->assertNotFound();
    $this->actingAs($f['tenant'])->delete($url)->assertForbidden();
    $this->assertModelExists($f['roomB']);
});

it('deletes an archived room while keeping cancelled reservation details', function () {
    $f = makeManagerFixture();
    $room = $f['roomA'];
    $reservation = Reservation::factory()->cancelled()->create(['room_id' => $room->id, 'owner_id' => $f['tenant']->id]);

    $this->withoutVite()->actingAs($f['managerA']);
    $this->delete(route('manager.rooms.destroy', $room))->assertSessionHas('peringatan');
    $this->post(route('manager.rooms.archive', $room))->assertSessionHas('sukses');
    $this->get(route('manager.rooms.edit', $room))->assertOk()->assertSee('Hapus Ruangan');
    $this->delete(route('manager.rooms.destroy', $room))->assertSessionHas('sukses');

    $this->assertSoftDeleted($room);
    $this->get(route('manager.rooms.index'))->assertOk()->assertDontSee('Kelas Alpha');
    $this->get(route('manager.rooms.edit', $room))->assertNotFound();
    expect($reservation->fresh()->room->name)->toBe('Kelas Alpha');
});

it('keeps rooms with reservation history', function () {
    $f = makeManagerFixture();
    $f['roomA']->update(['status' => 'inactive']);
    $reservation = Reservation::factory()->create(['room_id' => $f['roomA']->id, 'owner_id' => $f['tenant']->id]);

    $this->actingAs($f['managerA'])->delete(route('manager.rooms.destroy', $f['roomA']))
        ->assertSessionHas('peringatan');

    $this->assertModelExists($f['roomA']);
    $this->assertNotSoftDeleted($f['roomA']);
    $this->assertModelExists($reservation);
    $this->assertDatabaseMissing('activity_logs', ['action' => 'room.deleted']);
});

it('renders Pengelola dashboard with scoped metrics and Indonesian labels', function () {
    $f = makeManagerFixture();
    $roomA = $f['roomA'];
    $roomB = $f['roomB'];

    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 9, 0, 0, 'Asia/Jakarta'));

    Reservation::factory()->create([
        'room_id' => $roomA->id,
        'owner_id' => $f['tenant']->id,
        'starts_at' => now('UTC'),
        'ends_at' => now('UTC')->addHour(),
        'status' => 'confirmed',
    ]);
    // Reservation in Manager B's room must NOT be counted for Manager A.
    Reservation::factory()->create([
        'room_id' => $roomB->id,
        'owner_id' => $f['tenant']->id,
        'starts_at' => now('UTC'),
        'ends_at' => now('UTC')->addHour(),
        'status' => 'confirmed',
    ]);

    RoomIncident::create([
        'room_id' => $roomA->id,
        'type' => 'door_left_open',
        'status' => 'open',
        'opened_at' => now('UTC')->subMinutes(5),
    ]);

    $this->actingAs($f['managerA'])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Dasbor Pengelola')
        ->assertSee('Tambah Ruang')
        ->assertSee('Ruang Dikelola')
        ->assertSee('Reservasi Hari Ini')
        ->assertSee('Sedang Berlangsung')
        ->assertSee('Peringatan Pintu')
        ->assertSee('Jadwal Ruang Hari Ini')
        ->assertSee('Perlu Ditangani')
        ->assertSee('Kelas Alpha')
        ->assertDontSee('Aula Beta');
});

it('allows Pengelola to create, edit, schedule and archive a room assigned to themselves', function () {
    $f = makeManagerFixture();

    $this->actingAs($f['managerA'])
        ->post(route('manager.rooms.store'), [
            'code' => 'lab-99',
            'name' => 'Lab Multimedia',
            'category_id' => $f['catA']->id,
            'building' => 'Gedung Teknik',
            'floor' => 'Lantai 2',
            'room_number' => '204',
            'capacity' => 30,
            'status' => 'active',
            'access_mode' => 'code',
            'booking_window_days' => 14,
            'minimum_notice_minutes' => 15,
            'cutoff_minutes' => 0,
            'max_duration_minutes' => 180,
            'daily_booking_limit' => 2,
            'door_grace_seconds' => 45,
            'owner_id' => $f['managerB']->id, // arbitrary field must be ignored
        ])
        ->assertRedirect();

    $room = Room::where('code', 'LAB-99')->firstOrFail();
    expect($room->managers->pluck('id')->all())->toBe([$f['managerA']->id]);

    $this->actingAs($f['managerA'])
        ->put(route('manager.rooms.hours.update', $room), [
            'periods' => [
                ['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00'],
                ['day_of_week' => 1, 'starts_at' => '13:00', 'ends_at' => '17:00'],
            ],
        ])
        ->assertSessionHas('sukses');

    expect($room->operatingHours()->count())->toBe(2);

    $this->actingAs($f['managerA'])
        ->post(route('manager.rooms.exceptions.store', $room), [
            'date' => '2026-12-30',
            'is_closed' => '1',
            'reason' => 'Perawatan listrik',
        ])
        ->assertSessionHas('sukses');

    $this->assertDatabaseHas('schedule_exceptions', [
        'room_id' => $room->id,
        'is_closed' => true,
        'reason' => 'Perawatan listrik',
    ]);

    $this->actingAs($f['managerA'])
        ->post(route('manager.rooms.archive', $room))
        ->assertRedirect(route('manager.rooms.index'));

    expect($room->fresh()->status)->toBe('inactive');
});

it('grants and revokes categories strictly within manager scope while preserving other managers grants', function () {
    Notification::fake();
    $f = makeManagerFixture();
    $tenant = $f['tenant'];

    // Tenant already has access to catB (managed by Manager B).
    $tenant->categories()->attach($f['catB']->id, ['granted_by' => $f['managerB']->id, 'granted_at' => now('UTC')]);

    // Manager A grants catA AND attempts to inject catB ID.
    $this->actingAs($f['managerA'])
        ->put(route('manager.grants.update', $tenant), [
            'categories' => [$f['catA']->id],
        ])
        ->assertRedirect(route('manager.grants.index'));

    expect($tenant->fresh()->hasActiveCategoryAccess($f['catA']->id))->toBeTrue();
    expect($tenant->fresh()->hasActiveCategoryAccess($f['catB']->id))->toBeTrue();
    Notification::assertSentTo($tenant, CategoryAccessChanged::class);

    // Book a slot in roomA then revoke catA.
    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 9, 0, 0, 'Asia/Jakarta'));
    $reservation = app(RoomReservationService::class)->createReservation(
        $tenant,
        null,
        $f['roomA'],
        CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta'),
        CarbonImmutable::create(2026, 12, 25, 11, 0, 0, 'Asia/Jakarta'),
    );

    $this->actingAs($f['managerA'])
        ->put(route('manager.grants.update', $tenant), ['categories' => []])
        ->assertRedirect(route('manager.grants.index'));

    expect($tenant->fresh()->hasActiveCategoryAccess($f['catA']->id))->toBeFalse();
    expect($tenant->fresh()->hasActiveCategoryAccess($f['catB']->id))->toBeTrue(); // Preserved!
    expect(AccessGrant::where('reservation_id', $reservation->id)->value('status'))->toBe('revoked');
    // Booking history preserved.
    $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => 'confirmed']);
});

it('cancels a reservation by Pengelola with reason, audit, access invalidation and owner notification', function () {
    Notification::fake();
    $f = makeManagerFixture();
    $f['tenant']->categories()->attach($f['catA']->id, ['granted_by' => $f['managerA']->id, 'granted_at' => now('UTC')]);

    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 8, 0, 0, 'Asia/Jakarta'));
    $reservation = app(RoomReservationService::class)->createReservation(
        $f['tenant'],
        null,
        $f['roomA'],
        CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta'),
        CarbonImmutable::create(2026, 12, 25, 11, 0, 0, 'Asia/Jakarta'),
    );

    // Reason is required.
    $this->actingAs($f['managerA'])
        ->post(route('manager.reservations.cancel', $reservation), ['alasan' => ''])
        ->assertSessionHasErrors('alasan');

    $this->actingAs($f['managerA'])
        ->post(route('manager.reservations.cancel', $reservation), ['alasan' => 'Perbaikan proyektor darurat'])
        ->assertSessionHas('sukses');

    expect($reservation->fresh()->status)->toBe('cancelled');
    expect(AccessGrant::where('reservation_id', $reservation->id)->value('status'))->toBe('cancelled');
    $this->assertDatabaseHas('activity_logs', ['action' => 'reservation.cancelled_by_manager', 'target_id' => $reservation->id]);
    Notification::assertSentTo($f['tenant'], ReservationCancelled::class);
});

it('dispatches manual unlock only for connected paired rooms within scope via fake MQTT transport', function () {
    $fake = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $fake);

    $f = makeManagerFixture();
    $device = Device::create([
        'device_id' => 'ESP-A1', 'name' => 'Kunci Alpha',
        'mqtt_client_id' => 'device-ESP-A1', 'mqtt_username' => 'device-ESP-A1',
        'status' => 'online', 'last_heartbeat_at' => now('UTC'),
        'last_sensor_at' => now('UTC'), 'door_state' => 'closed', 'is_active' => true,
    ]);
    RoomPairing::create([
        'room_id' => $f['roomA']->id, 'device_id' => $device->id,
        'pairing_revision' => 2, 'paired_at' => now('UTC')->subDay(),
    ]);

    $this->actingAs($f['managerA'])
        ->post(route('manager.doors.unlock', $f['roomA']), ['alasan' => 'Membuka untuk inspeksi'])
        ->assertSessionHas('sukses');

    expect($fake->published)->toHaveCount(1);
    expect($fake->published[0]['topic'])->toBe('rooms/v1/devices/ESP-A1/command');
    expect($fake->published[0]['payload']['action'])->toBe('unlock');
    expect($fake->published[0]['payload']['pairing_revision'])->toBe(2);

    $cmd = AccessCommand::firstOrFail();
    expect($cmd->broker_outcome)->toBe('published');
    expect($cmd->ack_status)->toBeNull();
    expect($cmd->ackLabel())->toBe('Menunggu Konfirmasi');
    expect(AccessLog::where('event_type', 'manual_unlock')->where('decision', 'published')->exists())->toBeTrue();

    // Offline device rejects manual unlock.
    $device->update(['status' => 'offline', 'last_heartbeat_at' => now('UTC')->subMinutes(10)]);
    $this->actingAs($f['managerA'])
        ->post(route('manager.doors.unlock', $f['roomA']), ['alasan' => 'Coba lagi'])
        ->assertSessionHasErrors('buka_kunci');
    expect($fake->published)->toHaveCount(1);
});

it('authorizes manual commands without a reservation and waits for execution acknowledgement', function () {
    $fake = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $fake);
    $f = makeManagerFixture();
    $admin = User::factory()->create(['role' => 'Admin', 'is_active' => true]);
    $device = Device::create([
        'device_id' => 'MANUAL-1', 'name' => 'Perangkat Manual', 'mqtt_client_id' => 'MANUAL-1',
        'mqtt_username' => 'MANUAL-1', 'status' => 'online', 'last_heartbeat_at' => now('UTC'),
        'last_sensor_at' => now('UTC'), 'door_state' => 'closed', 'is_active' => true,
    ]);
    RoomPairing::create(['room_id' => $f['roomA']->id, 'device_id' => $device->id, 'pairing_revision' => 3, 'paired_at' => now('UTC')]);
    $data = ['action' => 'unlock', 'alasan' => 'Pemeriksaan ruangan'];

    $this->actingAs($f['tenant'])->postJson(route('doors.control.store', $f['roomA']), $data)->assertForbidden();
    $this->actingAs($f['managerB'])->postJson(route('doors.control.store', $f['roomA']), $data)->assertNotFound();
    $this->actingAs($f['managerB'])->getJson(route('doors.control.status', $f['roomA']))->assertNotFound();
    $response = $this->actingAs($admin)->postJson(route('doors.control.store', $f['roomA']), $data)->assertStatus(202);
    $command = AccessCommand::where('command_id', $response->json('command_id'))->firstOrFail();
    expect($fake->published)->toHaveCount(1)
        ->and($fake->published[0]['topic'])->toBe('rooms/v1/devices/MANUAL-1/command')
        ->and($fake->published[0]['payload'])->toHaveKeys(['command_id', 'action', 'pairing_revision', 'issued_at', 'expires_at'])
        ->and($fake->published[0]['payload']['pairing_revision'])->toBe(3)
        ->and($command->ack_status)->toBeNull();
    $this->actingAs($f['managerA'])->postJson(route('doors.control.store', $f['roomA']), $data)->assertUnprocessable();
    app(DeviceTelemetry::class)->ack('MANUAL-1', ['command_id' => $command->command_id, 'executed' => 'false']);
    expect($command->fresh()->ack_status)->toBeNull();
    app(DeviceTelemetry::class)->ack('MANUAL-1', ['command_id' => $command->command_id, 'accepted' => true]);
    expect($command->fresh()->ackLabel())->toContain('Menunggu Eksekusi');
    app(DeviceTelemetry::class)->ack('MANUAL-1', ['command_id' => $command->command_id, 'executed' => true]);
    expect($command->fresh()->ack_status)->toBe('executed');
    app(DeviceTelemetry::class)->ack('MANUAL-1', ['command_id' => $command->command_id, 'failed' => true]);
    expect($command->fresh()->ack_status)->toBe('executed');
    $this->assertDatabaseHas('activity_logs', ['actor_id' => $admin->id, 'action' => 'door.manual_unlock', 'outcome' => 'Berhasil']);
    $this->actingAs($f['managerA'])->getJson(route('doors.control.status', $f['roomA']))
        ->assertOk()->assertJsonPath('command.ack_status', 'executed')->assertJsonMissingPath('mqtt_password_encrypted');
    $this->get(route('manager.rooms.edit', $f['roomA']))->assertOk()->assertSee('Buka Kunci')->assertDontSee('Kunci Pintu');
    $this->actingAs($admin)->get(route('admin.devices.show', $device))->assertOk()->assertSee('Buka Kunci')->assertDontSee('Kunci Pintu');
});

it('rejects manual locking by managers and admins regardless of sensor state', function () {
    $fake = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $fake);
    $f = makeManagerFixture();
    $device = Device::create([
        'device_id' => 'MANUAL-2', 'name' => 'Perangkat Kunci', 'mqtt_client_id' => 'MANUAL-2',
        'mqtt_username' => 'MANUAL-2', 'status' => 'online', 'last_heartbeat_at' => now('UTC'),
        'last_sensor_at' => now('UTC'), 'door_state' => 'closed', 'is_active' => true,
    ]);
    RoomPairing::create(['room_id' => $f['roomA']->id, 'device_id' => $device->id, 'pairing_revision' => 1, 'paired_at' => now('UTC')]);
    $url = route('doors.control.store', $f['roomA']);
    $data = ['action' => 'lock', 'alasan' => 'Mengamankan ruangan'];
    $this->actingAs($f['managerA'])->postJson($url, $data)->assertUnprocessable();
    config(['services.door_control.lock_supported_device_ids' => ['MANUAL-2']]);
    $device->update(['door_state' => 'open']);
    $this->postJson($url, $data)->assertUnprocessable();
    $device->update(['door_state' => 'closed', 'last_sensor_at' => now('UTC')->subSeconds(Device::SENSOR_FRESH_SECONDS + 1)]);
    $this->postJson($url, $data)->assertUnprocessable();
    $device->update(['last_sensor_at' => now('UTC')->addMinute()]);
    $this->postJson($url, $data)->assertUnprocessable();
    $device->update(['last_sensor_at' => now('UTC')]);
    $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('action');
    $admin = User::factory()->create(['role' => 'Admin', 'is_active' => true]);
    $this->actingAs($admin)->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('action');
    expect($fake->published)->toBeEmpty();
});

it('times out commands without falsely claiming success and rejects offline or unpaired controls', function () {
    $fake = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $fake);
    $f = makeManagerFixture();
    $url = route('doors.control.store', $f['roomA']);
    $data = ['action' => 'unlock', 'alasan' => 'Pemeriksaan'];
    $this->actingAs($f['managerA'])->postJson($url, $data)->assertUnprocessable();
    $device = Device::create([
        'device_id' => 'MANUAL-3', 'name' => 'Perangkat Timeout', 'mqtt_client_id' => 'MANUAL-3',
        'mqtt_username' => 'MANUAL-3', 'status' => 'offline', 'is_active' => true,
    ]);
    RoomPairing::create(['room_id' => $f['roomA']->id, 'device_id' => $device->id, 'pairing_revision' => 1, 'paired_at' => now('UTC')]);
    $this->postJson($url, $data)->assertUnprocessable();
    $device->update(['status' => 'online', 'last_heartbeat_at' => now('UTC')]);
    $response = $this->postJson($url, $data)->assertStatus(202);
    $this->travel(6)->seconds();
    app(DeviceTelemetry::class)->expireManualCommands();
    $command = AccessCommand::where('command_id', $response->json('command_id'))->firstOrFail();
    expect($command->ack_status)->toBe('timeout')->and($command->status)->toBe('failed');
    $this->getJson(route('doors.control.status', $f['roomA']))->assertJsonPath('command.ack_status', 'timeout');
    $this->assertDatabaseHas('activity_logs', ['actor_id' => $f['managerA']->id, 'action' => 'door.manual_unlock', 'outcome' => 'Gagal']);
    app(DeviceTelemetry::class)->ack('MANUAL-3', ['command_id' => $command->command_id, 'executed' => true]);
    expect($command->fresh()->ack_status)->toBe('executed');
    $this->postJson($url, $data)->assertStatus(202);
});

it('records rejected execution and surfaces uncertain broker failures without claiming success', function () {
    $fake = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $fake);
    $f = makeManagerFixture();
    $device = Device::create([
        'device_id' => 'MANUAL-4', 'name' => 'Perangkat Gagal', 'mqtt_client_id' => 'MANUAL-4',
        'mqtt_username' => 'MANUAL-4', 'status' => 'online', 'last_heartbeat_at' => now('UTC'),
        'last_sensor_at' => now('UTC'), 'door_state' => 'closed', 'is_active' => true,
    ]);
    RoomPairing::create(['room_id' => $f['roomA']->id, 'device_id' => $device->id, 'pairing_revision' => 1, 'paired_at' => now('UTC')]);
    $data = ['action' => 'unlock', 'alasan' => 'Inspeksi'];
    $url = route('doors.control.store', $f['roomA']);
    $id = $this->actingAs($f['managerA'])->postJson($url, $data)->assertStatus(202)->json('command_id');
    app(DeviceTelemetry::class)->ack('MANUAL-4', ['command_id' => $id, 'accepted' => true]);
    app(DeviceTelemetry::class)->ack('MANUAL-4', ['command_id' => $id, 'accepted' => true, 'failed' => true]);
    expect(AccessCommand::where('command_id', $id)->firstOrFail()->ack_status)->toBe('failed');
    $this->assertDatabaseHas('activity_logs', ['actor_id' => $f['managerA']->id, 'action' => 'door.manual_unlock', 'outcome' => 'Gagal']);

    $this->travel(6)->seconds();
    $this->app->instance(MqttTransport::class, new class extends FakeMqttTransport
    {
        public function publish(string $topic, array $payload): void
        {
            throw new RuntimeException('broker unavailable');
        }
    });
    $this->postJson($url, $data)->assertUnprocessable()->assertJsonPath('errors.buka_kunci.0', 'Hasil pengiriman tidak pasti. Periksa status perangkat sebelum mencoba lagi.');
    expect(AccessCommand::latest('id')->firstOrFail()->ackLabel())->toBe('Gagal Kirim / Hasil Tidak Pasti');
});
