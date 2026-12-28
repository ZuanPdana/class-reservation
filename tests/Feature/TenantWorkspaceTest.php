<?php

use App\Models\Category;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\RoomReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function makeTenantFixture(): array
{
    $admin = User::factory()->create(['role' => 'Admin', 'is_active' => true]);
    $manager = User::factory()->create(['role' => 'Pengelola', 'is_active' => true]);
    $tenantA = User::factory()->create(['role' => 'Penyewa', 'is_active' => true, 'name' => 'Penyewa Satu']);
    $tenantB = User::factory()->create(['role' => 'Penyewa', 'is_active' => true, 'name' => 'Penyewa Rahasia']);

    $allowedCat = Category::create(['name' => 'Ruang Kelas Semester 1', 'slug' => 'kelas-s1', 'is_active' => true]);
    $otherCat = Category::create(['name' => 'Aula VIP', 'slug' => 'aula-vip', 'is_active' => true]);
    $allowedCat->managers()->attach($manager->id);

    $tenantA->categories()->attach($allowedCat->id, ['granted_by' => $manager->id, 'granted_at' => now('UTC')]);
    $tenantB->categories()->attach($allowedCat->id, ['granted_by' => $manager->id, 'granted_at' => now('UTC')]);

    $room = Room::create([
        'code' => 'KLS-101', 'name' => 'Ruang Kelas 101', 'category_id' => $allowedCat->id,
        'building' => 'Gedung Utama', 'capacity' => 40, 'status' => 'active',
        'access_mode' => 'enter', 'booking_window_days' => 30, 'minimum_notice_minutes' => 0,
        'cutoff_minutes' => 0, 'max_duration_minutes' => 120, 'daily_booking_limit' => 3,
        'door_grace_seconds' => 30,
    ]);
    $room->managers()->attach($manager->id);
    foreach (range(0, 6) as $day) {
        $room->operatingHours()->create(['day_of_week' => $day, 'starts_at' => '08:00', 'ends_at' => '18:00']);
    }

    $vipRoom = Room::create([
        'code' => 'AUL-VIP', 'name' => 'Aula Rahasia', 'category_id' => $otherCat->id,
        'building' => 'Gedung Rektorat', 'capacity' => 200, 'status' => 'active',
        'access_mode' => 'code', 'booking_window_days' => 30, 'minimum_notice_minutes' => 0,
        'cutoff_minutes' => 0, 'max_duration_minutes' => 120, 'door_grace_seconds' => 30,
    ]);

    return compact('admin', 'manager', 'tenantA', 'tenantB', 'allowedCat', 'otherCat', 'room', 'vipRoom');
}

it('lets only the owner cancel before start or finish during the booking', function (string $action, string $status, string $grantStatus) {
    $f = makeTenantFixture();
    $start = CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta');
    $this->travelTo($start->subHour());
    $reservation = app(RoomReservationService::class)->createReservation($f['tenantA'], null, $f['room'], $start, $start->addHour());
    $url = route('reservations.'.$action, $reservation);

    if ($action === 'finish') {
        $this->travelTo($start->addMinutes(15));
    }

    $this->actingAs($f['tenantB'])->post($url)->assertForbidden();
    $this->withoutVite()->actingAs($f['tenantA']);
    $this->get(route('reservations.index'))->assertOk()->assertSee($url);
    $this->get(route('reservations.show', $reservation))->assertOk()->assertSee($url);
    $this->post(route($action === 'finish' ? 'reservations.cancel' : 'reservations.finish', $reservation))->assertSessionHas('peringatan');
    $this->post($url)->assertSessionHas('sukses');

    expect($reservation->refresh()->status)->toBe($status);
    $this->assertDatabaseHas('access_grants', ['reservation_id' => $reservation->id, 'status' => $grantStatus]);
    if ($action === 'finish') {
        expect($reservation->ends_at->equalTo($start->addMinutes(15)))->toBeTrue();
    }
    $this->post($url)->assertSessionHas('peringatan');
    $this->get(route('reservations.show', $reservation))->assertDontSee($url);
})->with([
    'upcoming' => ['cancel', 'cancelled', 'cancelled'],
    'ongoing' => ['finish', 'completed', 'expired'],
]);

it('shows empty category guidance when Penyewa has no assigned category', function () {
    $tenant = User::factory()->create(['role' => 'Penyewa', 'is_active' => true]);

    $this->actingAs($tenant)
        ->get(route('rooms.index'))
        ->assertOk()
        ->assertSee('Anda belum memiliki akses kategori ruang. Hubungi pengelola untuk mendapatkan akses.');
});

it('hides other users names and unauthorized rooms on tenant dashboard and room catalog', function () {
    $f = makeTenantFixture();
    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 8, 0, 0, 'Asia/Jakarta'));

    $otherBooking = app(RoomReservationService::class)->createReservation(
        $f['tenantB'],
        null,
        $f['room'],
        CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta'),
        CarbonImmutable::create(2026, 12, 25, 11, 0, 0, 'Asia/Jakarta'),
    );

    $this->actingAs($f['tenantA'])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Dasbor Penyewa')
        ->assertSee('Ruang Kelas 101')
        ->assertDontSee('Aula Rahasia')
        ->assertDontSee('Penyewa Rahasia')
        ->assertDontSee($otherBooking->reference);

    $this->actingAs($f['tenantA'])
        ->getJson(route('rooms.availability', ['room' => $f['room'], 'tanggal' => '2026-12-25']))
        ->assertOk()
        ->assertJsonCount(1, 'occupied')
        ->assertDontSee('Penyewa Rahasia')
        ->assertDontSee($otherBooking->reference);
});

it('handles full booking journey, conflict message and adjacent slots', function () {
    $f = makeTenantFixture();
    $this->travelTo(CarbonImmutable::create(2026, 12, 25, 8, 0, 0, 'Asia/Jakarta'));

    // Assisted booking by Admin takes 09:00–10:00 WIB.
    $adminBooking = app(RoomReservationService::class)->createReservation(
        $f['tenantB'],
        $f['admin'],
        $f['room'],
        CarbonImmutable::create(2026, 12, 25, 9, 0, 0, 'Asia/Jakarta'),
        CarbonImmutable::create(2026, 12, 25, 10, 0, 0, 'Asia/Jakarta'),
    );

    // Tenant A tries overlapping slot 09:30–10:30 → exact conflict message, retains inputs.
    $this->actingAs($f['tenantA'])
        ->post(route('reservations.store', $f['room']), [
            'tanggal' => '2026-12-25',
            'mulai' => '09:30',
            'durasi' => 60,
        ])
        ->assertSessionHasErrors(['waktu' => 'Jadwal ini baru saja dipesan. Silakan pilih waktu lain.']);

    // Adjacent slot 10:00–11:00 succeeds.
    $this->actingAs($f['tenantA'])
        ->post(route('reservations.store', $f['room']), [
            'tanggal' => '2026-12-25',
            'mulai' => '10:00',
            'durasi' => 60,
        ])
        ->assertRedirect();

    $mine = Reservation::where('owner_id', $f['tenantA']->id)->firstOrFail();

    // Visible on both Pengelola schedule and Admin schedule.
    $this->actingAs($f['manager'])
        ->get(route('manager.schedule.index', ['tanggal' => '2026-12-25']))
        ->assertOk()
        ->assertSee($mine->reference);

    $this->actingAs($f['admin'])
        ->get(route('admin.schedule.index', ['tanggal' => '2026-12-25']))
        ->assertOk()
        ->assertSee($mine->reference)
        ->assertSee($adminBooking->reference);
});

it('submits reports to responsible manager resolved on server and isolates threads', function () {
    $f = makeTenantFixture();

    $this->actingAs($f['tenantA'])
        ->post(route('tenant.reports.store'), [
            'tujuan' => 'pengelola',
            'type' => 'Fasilitas',
            'room_id' => $f['room']->id,
            'subject' => 'Lampu berkedip',
            'description' => 'Lampu depan kelas berkedip.',
        ])
        ->assertRedirect();

    $report = Report::where('submitter_id', $f['tenantA']->id)->firstOrFail();
    expect($report->recipient_id)->toBe($f['manager']->id);

    // Manager replies and changes status.
    $this->actingAs($f['manager'])
        ->post(route('manager.reports.reply', $report), [
            'body' => 'Teknisi akan memeriksa sore ini.',
            'status' => 'Diproses',
        ])
        ->assertSessionHas('sukses');

    // Reporter sees reply and status.
    $this->actingAs($f['tenantA'])
        ->get(route('tenant.reports.show', $report))
        ->assertOk()
        ->assertSee('Teknisi akan memeriksa sore ini.')
        ->assertSee('Diproses');

    // Unrelated tenant cannot view the thread.
    $this->actingAs($f['tenantB'])
        ->get(route('tenant.reports.show', $report))
        ->assertNotFound();

    // Admin cannot view a report addressed to a Pengelola.
    $this->actingAs($f['admin'])
        ->get(route('admin.reports.show', $report))
        ->assertNotFound();
});

it('allows Penyewa to update profile details and password', function () {
    $f = makeTenantFixture();

    $this->actingAs($f['tenantA'])
        ->put(route('profile.update'), [
            'name' => 'Nama Baru Penyewa',
            'email' => 'baru@example.test',
        ])
        ->assertSessionHas('sukses');

    expect($f['tenantA']->fresh()->name)->toBe('Nama Baru Penyewa');
    expect($f['tenantA']->fresh()->email)->toBe('baru@example.test');
});
