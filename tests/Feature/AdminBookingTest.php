<?php

use App\Models\AccessGrant;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\User;
use App\Notifications\ReservationConfirmed;
use App\Services\RoomSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    // Afternoon, so bookings earlier in another day expose day-window mistakes.
    $this->travelTo(jakarta('2026-01-12 14:00'));
});

function assistedBooking(User $tenant, Room $room, string $date, string $start, int $minutes = 60): array
{
    return ['penyewa' => $tenant->id, 'ruang' => $room->id, 'tanggal' => $date, 'mulai' => $start, 'durasi' => $minutes];
}

test('an assisted booking records the Penyewa as owner and the Admin as creator', function () {
    Notification::fake();
    [$tenant, $room] = bookableRoom();
    $admin = adminUser();

    $response = $this->actingAs($admin)->post(route('admin.reservations.store'), assistedBooking($tenant, $room, '2026-01-13', '09:00'));

    $reservation = Reservation::sole();
    $response->assertRedirect(route('admin.reservations.show', $reservation))
        ->assertSessionHas('sukses', 'Reservasi '.$reservation->reference.' berhasil dibuat untuk '.$tenant->name.'.');
    expect($reservation->owner_id)->toBe($tenant->id)
        ->and($reservation->initiated_by)->toBe($admin->id)
        ->and($reservation->starts_at->equalTo(jakarta('2026-01-13 09:00')))->toBeTrue()
        ->and(AccessGrant::where('reservation_id', $reservation->id)->where('user_id', $tenant->id)->exists())->toBeTrue()
        ->and(ActivityLog::where('action', 'reservation.assisted')->where('actor_id', $admin->id)->exists())->toBeTrue();
    Notification::assertSentTo($tenant, ReservationConfirmed::class);
});

test('a booking is rejected for a category the Penyewa may not use', function () {
    [$tenant] = bookableRoom();
    $other = Room::factory()->openDaily()->create(['category_id' => Category::factory()->create()->id]);

    $this->actingAs(adminUser())
        ->post(route('admin.reservations.store'), assistedBooking($tenant, $other, '2026-01-13', '09:00'))
        ->assertSessionHasErrors('kategori');

    expect(Reservation::count())->toBe(0);
});

test('the daily quota counts the whole Jakarta day', function () {
    [$tenant, $room] = bookableRoom(['daily_booking_limit' => 1]);
    $admin = adminUser();
    $this->actingAs($admin)->post(route('admin.reservations.store'), assistedBooking($tenant, $room, '2026-01-13', '08:00'))->assertSessionHasNoErrors();

    $this->post(route('admin.reservations.store'), assistedBooking($tenant, $room, '2026-01-13', '10:00'))
        ->assertSessionHasErrors('kuota');

    expect(Reservation::count())->toBe(1);
});

test('a closed date rejects bookings and shows as maintenance', function () {
    [$tenant, $room] = bookableRoom();
    ScheduleException::create(['room_id' => $room->id, 'date' => '2026-01-13', 'is_closed' => true, 'reason' => 'Libur kampus']);

    $this->actingAs(adminUser())
        ->post(route('admin.reservations.store'), assistedBooking($tenant, $room, '2026-01-13', '09:00'))
        ->assertSessionHasErrors('jadwal');

    $row = app(RoomSchedule::class)->forDate(CarbonImmutable::parse('2026-01-13', 'Asia/Jakarta'))['rows'][0];
    expect(collect($row['segments'])->pluck('type')->unique()->values()->all())->toBe(['outside', 'maintenance']);
});

test('a slot claimed meanwhile keeps the input and offers nearby times', function () {
    [$tenant, $room] = bookableRoom();
    Reservation::factory()->between(jakarta('2026-01-13 09:00'), jakarta('2026-01-13 10:00'))->create(['room_id' => $room->id]);

    $this->actingAs(adminUser())
        ->post(route('admin.reservations.store'), assistedBooking($tenant, $room, '2026-01-13', '09:30'))
        ->assertRedirect(route('admin.reservations.slot', ['penyewa' => $tenant->id, 'ruang' => $room->id, 'tanggal' => '2026-01-13', 'durasi' => 60, 'mulai' => '09:30']))
        ->assertSessionHasErrors(['waktu' => 'Jadwal ini baru saja dipesan. Silakan pilih waktu lain.'])
        ->assertSessionHas('alternatif', ['08:00', '10:00', '10:30', '11:00']);

    expect(Reservation::count())->toBe(1);
});

test('the timeline keeps adjacent bookings, operating gaps and free slots distinct', function () {
    [, $room] = bookableRoom();
    foreach (['09:00' => '10:00', '10:00' => '11:00'] as $from => $to) {
        Reservation::factory()->between(jakarta('2026-01-13 '.$from), jakarta('2026-01-13 '.$to))->create(['room_id' => $room->id]);
    }

    $schedule = app(RoomSchedule::class)->forDate(CarbonImmutable::parse('2026-01-13', 'Asia/Jakarta'));

    $segments = collect($schedule['rows'][0]['segments']);
    expect($schedule['window'])->toBe([8 * 60, 16 * 60])
        ->and($segments->where('type', 'booked')->map(fn (array $s) => [$s['start'], $s['end']])->values()->all())->toBe([[540, 600], [600, 660]])
        ->and($segments->where('type', 'outside')->map(fn (array $s) => [$s['start'], $s['end']])->values()->all())->toBe([[0, 480], [960, 1440]])
        ->and($segments->where('type', 'available')->pluck('start')->all())->toBe([480, 660, 720, 780, 840, 900]);
});

test('past and too-early intervals today cannot be selected', function () {
    bookableRoom(['minimum_notice_minutes' => 60]);

    $segments = collect(app(RoomSchedule::class)->forDate(CarbonImmutable::parse('2026-01-12', 'Asia/Jakarta'))['rows'][0]['segments']);

    expect($segments->firstWhere('type', 'past'))->toMatchArray(['start' => 480, 'end' => 840])
        ->and($segments->firstWhere('type', 'unavailable'))->toMatchArray(['start' => 840, 'end' => 900])
        ->and($segments->firstWhere('type', 'available')['start'])->toBe(900);
});
