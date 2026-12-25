<?php

use App\Models\Device;
use App\Models\EmqxConfig;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomPairing;
use App\Models\User;
use App\Services\BrokerHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta('2026-01-12 10:00'));
});

function healthyBroker(): void
{
    EmqxConfig::create(['host' => 'broker.test', 'port' => 8883, 'scheme' => 'tls', 'status' => 'Siap']);
    app(BrokerHealth::class)->recordSubscriberHeartbeat();
}

test('today and ongoing figures use Jakarta boundaries and match their lists', function () {
    $booking = fn (string $from, string $to) => Reservation::factory()->between(jakarta($from), jakarta($to));
    $booking('2026-01-11 23:30', '2026-01-12 00:30')->create();
    $booking('2026-01-11 22:00', '2026-01-12 00:00')->create();
    $booking('2026-01-12 09:00', '2026-01-12 10:00')->create();
    $booking('2026-01-12 10:00', '2026-01-12 11:00')->create();
    $booking('2026-01-12 09:00', '2026-01-12 12:00')->cancelled()->create();
    $booking('2026-01-12 23:00', '2026-01-13 00:00')->create();
    $booking('2026-01-13 00:00', '2026-01-13 01:00')->create();
    $admin = adminUser();

    $metrics = $this->actingAs($admin)->get(route('dashboard'))->viewData('metrics');

    expect($metrics['today'])->toBe(4)->and($metrics['ongoing'])->toBe(1);
    expect($this->get(route('admin.reservations.index', ['waktu' => 'hari-ini']))->viewData('reservations')->total())->toBe(4)
        ->and($this->get(route('admin.reservations.index', ['waktu' => 'berlangsung']))->viewData('reservations')->total())->toBe(1);
});

test('connected devices count only fresh enabled devices and match the filtered list', function () {
    healthyBroker();
    Device::factory()->online()->create();
    Device::factory()->stale()->create();
    Device::factory()->offline()->create();
    Device::factory()->online()->create(['is_active' => false]);
    $admin = adminUser();

    $metrics = $this->actingAs($admin)->get(route('dashboard'))->viewData('metrics');

    expect($metrics['devices'])->toMatchArray(['connected' => 1, 'enabled' => 3, 'available' => true]);
    expect($this->get(route('admin.devices.index', ['status' => 'terhubung']))->viewData('devices')->total())->toBe(1)
        ->and($this->get(route('admin.devices.index', ['status' => 'terputus']))->assertSee(['Data Usang', 'Terputus'])->viewData('devices')->total())->toBe(2);
});

test('the scheduler marks silent devices offline and alerts once', function () {
    $admin = adminUser();
    $silent = Device::factory()->stale()->create();
    $fresh = Device::factory()->online()->create();

    Device::markStaleOffline();
    Device::markStaleOffline();

    expect($silent->fresh()->status)->toBe('offline')
        ->and($fresh->fresh()->status)->toBe('online')
        ->and($admin->unreadNotifications()->count())->toBe(1);
});

test('a missing broker or telemetry is reported instead of a zero', function () {
    $admin = adminUser();

    $this->actingAs($admin)->get(route('dashboard'))->assertSee('Belum ada perangkat');

    Device::factory()->stale()->create();

    $response = $this->get(route('dashboard'))
        ->assertSeeInOrder(['Perangkat Terhubung', 'tidak tersedia', 'Broker EMQX belum dikonfigurasi · 1 perangkat terdaftar']);
    expect($response->viewData('metrics')['devices'])->toMatchArray(['enabled' => 1, 'connected' => 0, 'available' => false]);
});

test('only unresolved reports addressed to Admin are counted', function () {
    $admin = adminUser();
    $manager = User::factory()->create(['role' => 'Pengelola']);
    Report::factory()->create();
    Report::factory()->create(['recipient_id' => $admin->id, 'status' => 'Diproses']);
    Report::factory()->create(['recipient_id' => $admin->id, 'status' => 'Selesai']);
    Report::factory()->create(['recipient_id' => $manager->id]);

    $metrics = $this->actingAs($admin)->get(route('dashboard'))->viewData('metrics');

    expect($metrics['reports'])->toBe(2)
        ->and($this->get(route('admin.reports.index', ['status' => 'terbuka']))->viewData('reports')->total())->toBe(2);
});

test('the trend groups by Jakarta start date, keeps empty days and skips cancellations', function () {
    Reservation::factory()->between(jakarta('2026-01-11 23:30'), jakarta('2026-01-12 00:30'))->create();
    Reservation::factory()->between(jakarta('2026-01-12 00:30'), jakarta('2026-01-12 01:30'))->create();
    Reservation::factory()->between(jakarta('2026-01-12 08:00'), jakarta('2026-01-12 09:00'))->cancelled()->create();

    $trend = $this->actingAs(adminUser())->get(route('dashboard'))->viewData('trend');

    expect(collect($trend)->mapWithKeys(fn (array $point) => [$point['date']->toDateString() => $point['count']])->all())->toBe([
        '2026-01-06' => 0, '2026-01-07' => 0, '2026-01-08' => 0, '2026-01-09' => 0, '2026-01-10' => 0, '2026-01-11' => 1, '2026-01-12' => 1,
    ]);
    expect($this->get(route('admin.reservations.index', ['mulai_tanggal' => '2026-01-12']))->viewData('reservations')->total())->toBe(1);
});

test('the queue shows one broker cause instead of each offline device', function () {
    $room = Room::factory()->create(['name' => 'Ruang Melati']);
    $device = Device::factory()->offline()->create();
    RoomPairing::create(['room_id' => $room->id, 'device_id' => $device->id, 'paired_at' => now()]);
    Reservation::factory()->between(jakarta('2026-01-12 13:00'), jakarta('2026-01-12 14:00'))->create(['room_id' => $room->id]);
    Device::factory()->count(2)->create();
    $admin = adminUser();

    $queue = $this->actingAs($admin)->get(route('dashboard'))->viewData('queue');

    expect(collect($queue)->pluck('title')->all())->toBe(['Broker EMQX belum dikonfigurasi', '2 perangkat belum dipasangkan']);

    healthyBroker();

    $queue = $this->get(route('dashboard'))->viewData('queue');

    expect(collect($queue)->pluck('title')->all())->toBe(['Perangkat terputus di Ruang Melati', '2 perangkat belum dipasangkan']);
});

test('the queue says everything is handled only when nothing is open', function () {
    healthyBroker();

    $this->actingAs(adminUser())->get(route('dashboard'))->assertSee('Semua kendala sudah ditangani');
});
