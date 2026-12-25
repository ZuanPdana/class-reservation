<?php

use App\Models\AccessGrant;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Notifications\AccountPasswordLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta('2026-01-12 10:00'));
});

test('a new account receives a setup link and no visible password', function () {
    Notification::fake();

    $this->actingAs(adminUser())
        ->post(route('admin.users.store'), ['name' => 'Sari', 'email' => 'sari@example.test', 'role' => 'Pengelola'])
        ->assertRedirect(route('admin.users.index'));

    $user = User::where('email', 'sari@example.test')->sole();
    expect($user->must_change_password)->toBeTrue()->and($user->role)->toBe('Pengelola');
    Notification::assertSentTo($user, AccountPasswordLink::class);
});

test('the emailed link sets a password and ends the forced change', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->post(route('password.update'), [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'rahasia-baru-1',
        'password_confirmation' => 'rahasia-baru-1',
    ])->assertRedirect(route('login'));

    expect($user->fresh())->must_change_password->toBeFalse()
        ->and(Hash::check('rahasia-baru-1', $user->fresh()->password))->toBeTrue();
});

test('a temporary password must be changed before using the application', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.edit'));

    $this->put(route('profile.password'), [
        'current_password' => 'password',
        'password' => 'rahasia-baru-1',
        'password_confirmation' => 'rahasia-baru-1',
    ])->assertRedirect(route('dashboard'));
});

test('deactivation previews, then cancels future bookings and revokes access', function () {
    [$tenant, $room] = bookableRoom();
    $ongoing = Reservation::factory()->between(jakarta('2026-01-12 09:00'), jakarta('2026-01-12 11:00'))->create(['room_id' => $room->id, 'owner_id' => $tenant->id]);
    $future = Reservation::factory()->between(jakarta('2026-01-13 09:00'), jakarta('2026-01-13 10:00'))->create(['room_id' => $room->id, 'owner_id' => $tenant->id]);
    foreach ([$ongoing, $future] as $reservation) {
        AccessGrant::create(['room_id' => $room->id, 'reservation_id' => $reservation->id, 'user_id' => $tenant->id, 'type' => 'reservation', 'starts_at' => $reservation->starts_at, 'ends_at' => $reservation->ends_at, 'totp_secret_encrypted' => 'JBSWY3DPEHPK3PXP']);
    }
    $admin = adminUser();

    $this->actingAs($admin)->get(route('admin.users.deactivation', $tenant))->assertSee([$ongoing->reference, $future->reference]);
    $this->post(route('admin.users.deactivate', $tenant))->assertSessionHasErrors('konfirmasi');
    $this->post(route('admin.users.deactivate', $tenant), ['konfirmasi' => '1'])->assertRedirect();

    expect($tenant->fresh()->is_active)->toBeFalse()
        ->and($future->fresh()->status)->toBe('cancelled')
        ->and($ongoing->fresh()->status)->toBe('confirmed')
        ->and(AccessGrant::where('reservation_id', $ongoing->id)->value('status'))->toBe('revoked')
        ->and(ActivityLog::where('action', 'account.deactivated')->value('description'))->toBe('1 reservasi mendatang dibatalkan, 1 akses dicabut.');
    $this->actingAs($tenant->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('Admin accounts cannot be managed', function () {
    $this->actingAs(adminUser())->get(route('admin.users.edit', adminUser()))->assertForbidden();
});

test('a scope change is reviewed, warns about orphaned rooms and leaves Penyewa grants alone', function () {
    [$tenant, $room, $category] = bookableRoom(['name' => 'Ruang Kenanga']);
    $manager = User::factory()->create(['role' => 'Pengelola']);
    $manager->managedRooms()->attach($room);
    $newRoom = Room::factory()->create(['name' => 'Ruang Cempaka']);
    $selection = ['rooms' => [$newRoom->id], 'categories' => [Category::factory()->create()->id]];
    $admin = adminUser();

    $this->actingAs($admin)->post(route('admin.scopes.review', $manager), $selection)
        ->assertSeeInOrder(['Ruangan ditambahkan', 'Ruang Cempaka', 'Ruangan dihapus', 'Ruang Kenanga', 'tanpa Pengelola aktif']);
    expect($manager->managedRooms()->pluck('rooms.id')->all())->toBe([$room->id]);

    $this->put(route('admin.scopes.update', $manager), $selection)->assertRedirect(route('admin.scopes.index'));

    expect($manager->managedRooms()->pluck('rooms.id')->all())->toBe([$newRoom->id])
        ->and($tenant->categories()->wherePivotNull('revoked_at')->pluck('categories.id')->all())->toBe([$category->id])
        ->and(ActivityLog::where('action', 'scope.updated')->value('description'))->toContain('Ruangan dihapus: Ruang Kenanga');
});
