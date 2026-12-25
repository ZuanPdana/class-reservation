<?php

use App\Models\Category;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('blocks cross-role and cross-scope access without leaking records', function () {
    $managerA = User::factory()->create(['role' => 'Pengelola', 'is_active' => true]);
    $managerB = User::factory()->create(['role' => 'Pengelola', 'is_active' => true]);
    $tenantA = User::factory()->create(['role' => 'Penyewa', 'is_active' => true]);
    $tenantB = User::factory()->create(['role' => 'Penyewa', 'is_active' => true]);

    $catB = Category::create(['name' => 'Cat B', 'slug' => 'cat-b', 'is_active' => true]);
    $catB->managers()->attach($managerB->id);
    $roomB = Room::create([
        'code' => 'RMB-1', 'name' => 'Room B', 'category_id' => $catB->id,
        'status' => 'active', 'access_mode' => 'enter', 'booking_window_days' => 30,
        'minimum_notice_minutes' => 0, 'cutoff_minutes' => 0, 'max_duration_minutes' => 120, 'door_grace_seconds' => 30,
    ]);
    $roomB->managers()->attach($managerB->id);

    $resB = Reservation::factory()->create([
        'room_id' => $roomB->id,
        'owner_id' => $tenantB->id,
        'status' => 'confirmed',
    ]);
    $reportB = Report::factory()->create([
        'submitter_id' => $tenantB->id,
        'recipient_id' => $managerB->id,
        'room_id' => $roomB->id,
    ]);

    // Manager A cannot access Manager B's room, category, reservation, door unlock, or report.
    $this->actingAs($managerA)->get(route('manager.rooms.edit', $roomB))->assertNotFound();
    $this->actingAs($managerA)->get(route('manager.categories.edit', $catB))->assertNotFound();
    $this->actingAs($managerA)->get(route('manager.reservations.show', $resB))->assertNotFound();
    $this->actingAs($managerA)->post(route('manager.doors.unlock', $roomB), ['alasan' => 'uji'])->assertNotFound();
    $this->actingAs($managerA)->get(route('manager.reports.show', $reportB))->assertNotFound();

    // Manager A cannot access Admin routes.
    $this->actingAs($managerA)->get(route('admin.emqx.show'))->assertForbidden();
    $this->actingAs($managerA)->get(route('admin.users.index'))->assertForbidden();

    // Penyewa A cannot access Penyewa B's reservation or report, nor manager/admin routes.
    $this->actingAs($tenantA)->get(route('reservations.show', $resB))->assertNotFound();
    $this->actingAs($tenantA)->get(route('tenant.reports.show', $reportB))->assertNotFound();
    $this->actingAs($tenantA)->get(route('manager.rooms.index'))->assertForbidden();
    $this->actingAs($tenantA)->get(route('admin.devices.index'))->assertForbidden();
});
