<?php

use App\Models\AccessGrant;
use App\Models\Device;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\User;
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

test('a guest is sent to sign in', function () {
    $this->get(route('admin.devices.index'))->assertRedirect(route('login'));
});

test('every Admin page renders Indonesian content without tenant codes or unlock controls', function () {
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
            ->not->toContain('Buka Kunci')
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
