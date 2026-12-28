<?php

use App\Models\AccessGrant;
use App\Models\Category;
use App\Models\Device;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomIncident;
use App\Models\RoomPairing;
use App\Models\User;
use App\Services\AccessService;
use App\Services\DeviceTelemetry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use OTPHP\TOTP;

uses(LazilyRefreshDatabase::class);

function makeAccessFixture(): array
{
    $manager = User::factory()->create(['role' => 'Pengelola', 'is_active' => true]);
    $tenantA = User::factory()->create(['role' => 'Penyewa', 'is_active' => true]);
    $tenantB = User::factory()->create(['role' => 'Penyewa', 'is_active' => true]);

    $cat = Category::create(['name' => 'Ruang Uji', 'slug' => 'ruang-uji', 'is_active' => true]);
    $cat->managers()->attach($manager->id);
    $tenantA->categories()->attach($cat->id, ['granted_by' => $manager->id, 'granted_at' => now('UTC')]);
    $tenantB->categories()->attach($cat->id, ['granted_by' => $manager->id, 'granted_at' => now('UTC')]);

    $room = Room::create([
        'code' => 'LAB-T1', 'name' => 'Lab Akses', 'category_id' => $cat->id,
        'status' => 'active', 'access_mode' => 'enter', 'booking_window_days' => 30,
        'minimum_notice_minutes' => 0, 'cutoff_minutes' => 0, 'max_duration_minutes' => 120,
        'door_grace_seconds' => 30,
    ]);
    $room->managers()->attach($manager->id);
    foreach (range(0, 6) as $day) {
        $room->operatingHours()->create(['day_of_week' => $day, 'starts_at' => '08:00', 'ends_at' => '18:00']);
    }

    $device = Device::create([
        'device_id' => 'ESP-T1', 'name' => 'Kunci Uji',
        'mqtt_client_id' => 'device-ESP-T1', 'mqtt_username' => 'device-ESP-T1',
        'status' => 'online', 'last_heartbeat_at' => now('UTC'),
        'last_sensor_at' => now('UTC')->subSeconds(10), 'door_state' => 'closed', 'is_active' => true,
    ]);
    RoomPairing::create(['room_id' => $room->id, 'device_id' => $device->id, 'pairing_revision' => 1, 'paired_at' => now('UTC')->subDay()]);

    return compact('manager', 'tenantA', 'tenantB', 'cat', 'room', 'device');
}

it('enforces exact Enter to Code transition at 09.59 vs 10.00 WIB and single-use TOTP consumption', function () {
    $f = makeAccessFixture();
    $service = app(AccessService::class);

    $slot1Start = CarbonImmutable::create(2026, 12, 25, 9, 0, 0, 'Asia/Jakarta')->utc();
    $slot1End = CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta')->utc();
    $slot2End = CarbonImmutable::create(2026, 12, 25, 11, 0, 0, 'Asia/Jakarta')->utc();

    $res1 = Reservation::create([
        'reference' => 'RSV-ENT1', 'room_id' => $f['room']->id, 'owner_id' => $f['tenantA']->id,
        'starts_at' => $slot1Start, 'ends_at' => $slot1End, 'status' => 'confirmed', 'access_mode' => 'enter',
    ]);
    $secret1 = TOTP::generate()->getSecret();
    AccessGrant::create([
        'room_id' => $f['room']->id, 'reservation_id' => $res1->id, 'user_id' => $f['tenantA']->id,
        'type' => 'reservation', 'starts_at' => $slot1Start, 'ends_at' => $slot1End,
        'totp_secret_encrypted' => $secret1, 'status' => 'active',
    ]);

    $res2 = Reservation::create([
        'reference' => 'RSV-COD1', 'room_id' => $f['room']->id, 'owner_id' => $f['tenantB']->id,
        'starts_at' => $slot1End, 'ends_at' => $slot2End, 'status' => 'confirmed', 'access_mode' => 'code',
    ]);
    $secret2 = TOTP::generate()->getSecret();
    $grant2 = AccessGrant::create([
        'room_id' => $f['room']->id, 'reservation_id' => $res2->id, 'user_id' => $f['tenantB']->id,
        'type' => 'reservation', 'starts_at' => $slot1End, 'ends_at' => $slot2End,
        'totp_secret_encrypted' => $secret2, 'status' => 'active',
    ]);

    // At 09:59 WIB, Enter is allowed.
    $at0959 = CarbonImmutable::create(2026, 12, 25, 9, 59, 0, 'Asia/Jakarta')->utc();
    $enter0959 = $service->evaluateKeypadRequest($f['device'], ['request_id' => 'req-1', 'type' => 'enter'], $at0959);
    expect($enter0959['decision'])->toBe('allow');

    // Duplicate request_id is deduplicated (does not re-allow actuation).
    $dup = $service->evaluateKeypadRequest($f['device'], ['request_id' => 'req-1', 'type' => 'enter'], $at0959);
    expect($dup['decision'])->toBe('duplicate');

    // At 10:00 WIB, Enter is rejected because slot 2 is Code mode.
    $at1000 = CarbonImmutable::create(2026, 12, 25, 10, 0, 5, 'Asia/Jakarta')->utc();
    $enter1000 = $service->evaluateKeypadRequest($f['device'], ['request_id' => 'req-2', 'type' => 'enter'], $at1000);
    expect($enter1000['decision'])->toBe('deny');

    // Previous slot's TOTP code is rejected at 10:00 WIB.
    $totp1 = TOTP::createFromSecret($secret1);
    $totp1->setDigits(6);
    $totp1->setPeriod(30);
    $oldCode = $service->evaluateKeypadRequest($f['device'], ['request_id' => 'req-3', 'type' => 'code', 'digits' => $totp1->at($at1000->getTimestamp())], $at1000);
    expect($oldCode['decision'])->toBe('deny');

    expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'before', 'type' => '*'], $at1000)['decision'])->toBe('deny');

    $totp2 = TOTP::createFromSecret($secret2);
    $totp2->setDigits(6);
    $totp2->setPeriod(30);
    $validDigits = str_pad($totp2->at($at1000->getTimestamp()), 6, '0', STR_PAD_LEFT);
    $ok = $service->evaluateKeypadRequest($f['device'], ['request_id' => 'req-4', 'type' => 'code', 'digits' => $validDigits], $at1000);
    expect($ok['decision'])->toBe('allow');

    $replay = $service->evaluateKeypadRequest($f['device'], ['request_id' => 'req-5', 'type' => 'code', 'digits' => $validDigits], $at1000);
    expect($replay['decision'])->toBe('deny');

    $ownerEval = $service->evaluateGrantForOwner($grant2, $f['tenantB'], $at1000);
    expect($ownerEval['state'])->toBe('active_enter');
    expect($ownerEval['message'])->toContain('Tekan *');
    expect($ownerEval['code'])->toBeNull();

    expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'again', 'type' => '*'], $at1000)['decision'])->toBe('allow');
    expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'later', 'type' => 'enter'], $slot2End->subSecond())['decision'])->toBe('allow');
    expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'expired', 'type' => '*'], $slot2End)['decision'])->toBe('deny');

    $grant2->update(['status' => 'revoked']);
    expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'revoked', 'type' => 'star'], $at1000->addMinute())['decision'])->toBe('deny');
});

it('serves access code only to owner with no-store header and never leaks to another user', function () {
    $f = makeAccessFixture();
    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 10, 0, 5, 'Asia/Jakarta'));
    $f['device']->update(['last_heartbeat_at' => now('UTC')]);

    $res = Reservation::create([
        'reference' => 'RSV-PRIV', 'room_id' => $f['room']->id, 'owner_id' => $f['tenantA']->id,
        'starts_at' => now('UTC')->subMinutes(5), 'ends_at' => now('UTC')->addMinutes(55),
        'status' => 'confirmed', 'access_mode' => 'code',
    ]);
    $grant = AccessGrant::create([
        'room_id' => $f['room']->id, 'reservation_id' => $res->id, 'user_id' => $f['tenantA']->id,
        'type' => 'reservation', 'starts_at' => $res->starts_at, 'ends_at' => $res->ends_at,
        'totp_secret_encrypted' => TOTP::generate()->getSecret(), 'status' => 'active',
    ]);

    $response = $this->actingAs($f['tenantA'])
        ->getJson(route('tenant.access.code', $grant))
        ->assertOk()
        ->assertJsonPath('can_show_code', true)
        ->assertJsonPath('state', 'active_code');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect(strlen((string) $response->json('code')))->toBe(6);

    // HTML reservation page must NOT embed the raw TOTP digits directly.
    $this->actingAs($f['tenantA'])
        ->get(route('reservations.show', $res))
        ->assertOk()
        ->assertDontSee((string) $response->json('code'));

    // Different tenant gets 404.
    $this->actingAs($f['tenantB'])
        ->getJson(route('tenant.access.code', $grant))
        ->assertNotFound();
});

it('keeps temporary requests independent of automatic code refreshes and warns on repeated submissions', function () {
    $f = makeAccessFixture();
    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta'));
    $f['device']->update(['last_heartbeat_at' => now('UTC')]);
    $this->withoutVite()->actingAs($f['tenantA']);
    $url = route('tenant.access.temporary', $f['room']);
    $index = route('tenant.access.index');
    $this->get($index)->assertOk()->assertSee($url);
    $this->post($url)->assertRedirect($index)->assertSessionHas('sukses');
    $grant = AccessGrant::query()->where('type', 'temporary')->sole();
    $this->get($index)->assertOk()->assertSee('Aktif (Mode Kode)');

    for ($i = 0; $i < 12; $i++) {
        $this->getJson(route('tenant.access.code', $grant))->assertOk()->assertJsonPath('can_show_code', true);
    }

    for ($i = 1; $i < 10; $i++) {
        $this->post($url)->assertRedirect($index)->assertSessionHas('sukses');
    }

    $this->post($url)->assertRedirect($index)->assertSessionHas('peringatan')->assertHeader('Retry-After');
    $this->assertDatabaseCount('access_grants', 1);
    $this->travel(61)->seconds();
    $this->post($url)->assertSessionHas('sukses');
});

it('finishes only the active booking from the keypad without unlocking the door', function (string $mode) {
    $f = makeAccessFixture();
    $now = CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta')->utc();
    $this->travelTo($now);
    $service = app(AccessService::class);
    $reservation = Reservation::factory()->between($now->subMinutes(10), $now->addMinutes(50))->create([
        'room_id' => $f['room']->id, 'owner_id' => $f['tenantA']->id, 'access_mode' => $mode,
    ]);
    $grant = AccessGrant::create([
        'room_id' => $f['room']->id, 'reservation_id' => $reservation->id, 'user_id' => $f['tenantA']->id,
        'type' => 'reservation', 'starts_at' => $reservation->starts_at, 'ends_at' => $reservation->ends_at,
        'totp_secret_encrypted' => TOTP::generate()->getSecret(), 'status' => 'active',
    ]);
    $finish = ['type' => 'code', 'digits' => '000000'];
    expect($service->evaluateKeypadRequest($f['device'], $finish + ['request_id' => 'early'], $now->subHour())['decision'])->toBe('deny');
    if ($mode === 'code') {
        expect($service->evaluateKeypadRequest($f['device'], $finish + ['request_id' => 'unverified'])['decision'])->toBe('deny');
        $digits = $service->evaluateGrantForOwner($grant, $f['tenantA'])['code'];
        expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'verify', 'type' => 'code', 'digits' => $digits])['decision'])->toBe('allow');
    }

    expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'short', 'type' => 'code', 'digits' => '0000'])['decision'])->toBe('deny');
    $payload = $finish + ['request_id' => 'checkout'];
    expect($service->evaluateKeypadRequest($f['device'], $payload)['decision'])->toBe('finished');
    expect($reservation->refresh()->status)->toBe('completed');
    expect($reservation->ends_at->equalTo($now))->toBeTrue();
    expect($grant->refresh()->status)->toBe('expired');
    expect($service->evaluateKeypadRequest($f['device'], $payload)['decision'])->toBe('duplicate');
    expect($service->evaluateKeypadRequest($f['device'], ['request_id' => 'after', 'type' => '*'])['decision'])->toBe('deny');
    $this->assertDatabaseHas('activity_logs', ['action' => 'reservation.finished_by_keypad', 'target_id' => $reservation->id]);
    $this->assertDatabaseCount('access_commands', 0);
})->with(['enter', 'code']);

it('caps temporary grant expiry at the next booking start time', function () {
    $f = makeAccessFixture();
    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 9, 59, 0, 'Asia/Jakarta'));

    // Next booking starts in 60 seconds (at 10:00 WIB).
    Reservation::create([
        'reference' => 'RSV-NEXT', 'room_id' => $f['room']->id, 'owner_id' => $f['tenantB']->id,
        'starts_at' => CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 25, 11, 0, 0, 'Asia/Jakarta')->utc(),
        'status' => 'confirmed', 'access_mode' => 'code',
    ]);

    $grant = app(AccessService::class)->requestTemporaryGrant($f['tenantA'], $f['room']);
    expect($grant->ends_at->toIso8601String())
        ->toBe(CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta')->utc()->toIso8601String());
});

it('opens one incident and notifies managers when a fresh open reading exceeds the room grace period', function () {
    $f = makeAccessFixture();
    $slotEnd = CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta')->utc();
    $reservation = Reservation::create([
        'reference' => 'RSV-GRACE', 'room_id' => $f['room']->id, 'owner_id' => $f['tenantA']->id,
        'starts_at' => $slotEnd->subHour(), 'ends_at' => $slotEnd, 'status' => 'confirmed', 'access_mode' => 'enter',
    ]);
    $this->travelTo($slotEnd->addSeconds(29));
    $f['device']->update([
        'last_heartbeat_at' => now('UTC'),
        'last_sensor_at' => $slotEnd->subMinute(),
        'door_state' => 'open',
    ]);
    $telemetry = app(DeviceTelemetry::class);

    $telemetry->checkOverdueOpenDoors(CarbonImmutable::instance(now('UTC')));
    expect(RoomIncident::where('room_id', $f['room']->id)->where('status', 'open')->count())->toBe(0);

    $incidentTime = $slotEnd->addSeconds(30);
    $telemetry->checkOverdueOpenDoors($incidentTime);
    $telemetry->checkOverdueOpenDoors($incidentTime->addSeconds(5));

    $incident = RoomIncident::where('room_id', $f['room']->id)->where('status', 'open')->firstOrFail();
    expect($incident->reservation_id)->toBe($reservation->id)
        ->and($f['manager']->unreadNotifications()->count())->toBe(1);
});

it('does not create an open-door incident from a stale Hall reading', function () {
    $f = makeAccessFixture();
    $moment = CarbonImmutable::create(2026, 12, 25, 10, 6, 0, 'Asia/Jakarta')->utc();
    Reservation::create([
        'reference' => 'RSV-STALE', 'room_id' => $f['room']->id, 'owner_id' => $f['tenantA']->id,
        'starts_at' => $moment->subHour(), 'ends_at' => $moment->subMinutes(5), 'status' => 'confirmed', 'access_mode' => 'enter',
    ]);
    $this->travelTo($moment);
    $f['device']->update([
        'last_heartbeat_at' => now('UTC'),
        'last_sensor_at' => $moment->subSeconds(Device::SENSOR_FRESH_SECONDS + 1),
        'door_state' => 'open',
    ]);

    app(DeviceTelemetry::class)->checkOverdueOpenDoors(CarbonImmutable::instance(now('UTC')));

    expect(RoomIncident::where('room_id', $f['room']->id)->where('status', 'open')->count())->toBe(0)
        ->and($f['manager']->unreadNotifications()->count())->toBe(0);
});

it('scopes live door readings to the current manager and tenant room permissions', function () {
    $f = makeAccessFixture();
    $otherCategory = Category::create(['name' => 'Kategori Rahasia', 'slug' => 'kategori-rahasia', 'is_active' => true]);
    $otherRoom = Room::create([
        'code' => 'RAHASIA-1', 'name' => 'Ruang Rahasia', 'category_id' => $otherCategory->id,
        'status' => 'active', 'access_mode' => 'enter', 'booking_window_days' => 30,
        'minimum_notice_minutes' => 0, 'cutoff_minutes' => 0, 'max_duration_minutes' => 120, 'door_grace_seconds' => 30,
    ]);

    $this->actingAs($f['manager'])->get(route('door-status.dashboard'))
        ->assertOk()->assertSee('Lab Akses')->assertDontSee('Ruang Rahasia');
    $this->actingAs($f['tenantA'])->get(route('door-status.dashboard'))
        ->assertOk()->assertSee('Lab Akses')->assertDontSee('Ruang Rahasia');
    $this->actingAs($f['tenantA'])->get(route('rooms.door-status', $otherRoom))->assertNotFound();
    $this->actingAs($f['manager'])->get(route('rooms.door-status', $otherRoom))->assertNotFound();
});

it('runs the door incident lifecycle while keeping recent Hall state separate from connectivity', function () {
    $f = makeAccessFixture();
    $telemetry = app(DeviceTelemetry::class);

    $slotEnd = CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta')->utc();
    $this->travelTo($slotEnd->addMinutes(2));
    $f['device']->update(['last_heartbeat_at' => now('UTC'), 'last_sensor_at' => $slotEnd->subMinute(), 'door_state' => 'closed']);

    Reservation::create([
        'reference' => 'RSV-INC', 'room_id' => $f['room']->id, 'owner_id' => $f['tenantA']->id,
        'starts_at' => $slotEnd->subHour(), 'ends_at' => $slotEnd, 'status' => 'confirmed', 'access_mode' => 'enter',
    ]);

    $openAt = $slotEnd->addSeconds(45);
    $telemetry->sensor('ESP-T1', [
        'event_id' => 'evt-open-1', 'sensor_change' => 'open', 'event_type' => 'sensor_change', 'observed_at' => $openAt->toIso8601String(),
    ]);
    // Duplicate event_id & second open event must NOT create a second incident.
    $telemetry->sensor('ESP-T1', [
        'event_id' => 'evt-open-1', 'sensor_change' => 'open', 'event_type' => 'sensor_change', 'observed_at' => $openAt->addSeconds(5)->toIso8601String(),
    ]);
    $telemetry->sensor('ESP-T1', [
        'event_id' => 'evt-open-2', 'sensor_change' => 'open', 'event_type' => 'sensor_change', 'observed_at' => $openAt->addSeconds(15)->toIso8601String(),
    ]);

    expect(RoomIncident::where('room_id', $f['room']->id)->where('status', 'open')->count())->toBe(1);
    expect($f['manager']->unreadNotifications()->count())->toBe(1);

    // Reading the notification leaves the incident open.
    $notif = $f['manager']->notifications()->firstOrFail();
    $this->actingAs($f['manager'])->post(route('notifications.read', $notif->id))->assertRedirect();
    expect(RoomIncident::where('room_id', $f['room']->id)->where('status', 'open')->count())->toBe(1);

    // Out-of-order stale closed event is ignored.
    $telemetry->sensor('ESP-T1', [
        'event_id' => 'evt-old-close', 'sensor_change' => 'closed', 'observed_at' => $openAt->subSeconds(10)->toIso8601String(),
    ]);
    expect(RoomIncident::where('room_id', $f['room']->id)->where('status', 'open')->count())->toBe(1);

    // Fresh closed event resolves the incident.
    $telemetry->sensor('ESP-T1', [
        'event_id' => 'evt-close-1', 'sensor_change' => 'closed', 'observed_at' => $openAt->addSeconds(30)->toIso8601String(),
    ]);
    expect(RoomIncident::where('room_id', $f['room']->id)->where('status', 'open')->count())->toBe(0);
    expect(RoomIncident::where('room_id', $f['room']->id)->where('status', 'resolved')->count())->toBe(1);

    // Connectivity and the latest Hall reading are displayed separately.
    $f['device']->update(['status' => 'offline', 'last_heartbeat_at' => now('UTC')->subMinutes(10)]);
    expect($f['device']->fresh()->doorStateLabel())->toBe('Pintu Tertutup');

    $this->travelTo(now('UTC')->addSeconds(Device::SENSOR_FRESH_SECONDS + 1));
    expect($f['device']->fresh()->doorStateLabel())->toBe('Status Tidak Diketahui');
});
