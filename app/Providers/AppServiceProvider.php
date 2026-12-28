<?php

namespace App\Providers;

use App\Contracts\MqttTransport;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\RoomIncident;
use App\Observers\ReservationObserver;
use App\Services\FakeMqttTransport;
use App\Services\PhpMqttTransport;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            MqttTransport::class,
            fn () => config('emqx.transport') === 'fake' ? new FakeMqttTransport : new PhpMqttTransport,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Reservation::observe(ReservationObserver::class);

        RateLimiter::for('temporary-access', fn (Request $request): Limit => Limit::perMinute(10)
            ->by($request->user()->id)
            ->response(fn (Request $request, array $headers): RedirectResponse => redirect()
                ->route('tenant.access.index')
                ->withHeaders($headers)
                ->with('peringatan', 'Batas permintaan kode sementara tercapai. Coba lagi dalam '.$headers['Retry-After'].' detik.')));

        View::composer('layouts.admin', function ($view): void {
            $user = auth()->user();
            $role = $user?->role;

            $openReportCount = match ($role) {
                'Admin' => rescue(fn () => Report::query()->addressedToAdmin()->where('status', 'Baru')->count()),
                'Pengelola' => rescue(fn () => Report::query()->where('recipient_id', $user->id)->where('status', 'Baru')->count()),
                default => 0,
            };

            $doorAlertCount = $role === 'Pengelola'
                ? rescue(fn () => RoomIncident::query()
                    ->whereIn('room_id', $user->managedRooms()->pluck('rooms.id'))
                    ->where('status', 'open')
                    ->count())
                : 0;

            $view->with([
                'openReportCount' => $openReportCount,
                'doorAlertCount' => $doorAlertCount,
                'unreadNotificationCount' => $user ? $user->unreadNotifications()->count() : 0,
                'recentNotifications' => $user ? $user->notifications()->limit(6)->get() : collect(),
                'isSimulation' => config('emqx.transport') === 'fake',
            ]);
        });
    }
}
