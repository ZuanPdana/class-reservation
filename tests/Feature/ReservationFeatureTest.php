<?php

use App\Models\Category;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createReservationSetup(): array
{
    $tenant = User::factory()->create([
        'role' => 'Penyewa',
        'is_active' => true,
    ]);
    $category = Category::create([
        'name' => 'Ruang Kelas Semester 1',
        'slug' => 'kelas-1',
        'is_active' => true,
    ]);
    $tenant->categories()->attach($category->id, [
        'granted_at' => now(),
    ]);
    $room = Room::create([
        'code' => 'TEST-101',
        'name' => 'Ruang Uji',
        'category_id' => $category->id,
        'status' => 'active',
        'access_mode' => 'enter',
        'booking_window_days' => 30,
        'minimum_notice_minutes' => 0,
        'cutoff_minutes' => 0,
        'max_duration_minutes' => 120,
        'door_grace_seconds' => 30,
    ]);

    $future = CarbonImmutable::now('Asia/Jakarta')->addDays(2)->startOfDay();
    while (! in_array($future->dayOfWeek, [1, 2, 3, 4, 5], true)) {
        $future = $future->addDay();
    }

    $room->operatingHours()->create([
        'day_of_week' => $future->dayOfWeek,
        'starts_at' => '08:00',
        'ends_at' => '16:00',
    ]);

    return [$tenant, $room, $future];
}

test('Penyewa login redirects to dashboard', function () {
    $tenant = User::factory()->create([
        'role' => 'Penyewa',
        'email' => 'penyewa@example.test',
        'password' => bcrypt('password'),
    ]);

    $this->post('/masuk', [
        'email' => 'penyewa@example.test',
        'password' => 'password',
    ])->assertRedirect('/dashboard');
});

test('adjacent reservations both succeed while overlap fails', function () {
    [$tenant, $room, $future] = createReservationSetup();

    $firstStart = $future->setTime(9, 0)->utc();
    $firstEnd = $future->setTime(10, 0)->utc();

    $this->actingAs($tenant)->post(route('reservations.store', $room), [
        'tanggal' => $firstStart->setTimezone('Asia/Jakarta')->toDateString(),
        'mulai' => '09:00',
        'durasi' => 60,
    ])->assertRedirect();

    $this->assertDatabaseHas('reservations', [
        'room_id' => $room->id,
        'owner_id' => $tenant->id,
        'status' => 'confirmed',
    ]);

    $this->actingAs($tenant)->post(route('reservations.store', $room), [
        'tanggal' => $firstStart->setTimezone('Asia/Jakarta')->toDateString(),
        'mulai' => '10:00',
        'durasi' => 60,
    ])->assertRedirect();

    $this->actingAs($tenant)->post(route('reservations.store', $room), [
        'tanggal' => $firstStart->setTimezone('Asia/Jakarta')->toDateString(),
        'mulai' => '09:30',
        'durasi' => 60,
    ])->assertSessionHasErrors('waktu');
});
