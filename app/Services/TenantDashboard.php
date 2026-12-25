<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Scoped data builder for the Penyewa dashboard.
 * Keeps private TOTP codes completely off the dashboard summary.
 */
class TenantDashboard
{
    public function __construct(private RoomSchedule $schedule) {}

    /**
     * @return array<string, mixed>
     */
    public function viewData(Request $request, User $tenant): array
    {
        $categoryIds = $tenant->activeCategoryIds();
        $now = now('UTC');

        $featured = $tenant->reservations()
            ->with(['room.category:id,name'])
            ->where('status', 'confirmed')
            ->where('ends_at', '>', $now)
            ->orderBy('starts_at')
            ->first();

        $myReservations = $tenant->reservations()
            ->with(['room:id,name,code,building,location'])
            ->where('status', '!=', 'cancelled')
            ->where('ends_at', '>', $now)
            ->orderBy('starts_at')
            ->limit(5)
            ->get();

        return [
            ...$this->schedule->viewData($request, $tenant, 'tenant', null, $categoryIds),
            'hasCategories' => $categoryIds !== [],
            'featured' => $featured,
            'myReservations' => $myReservations,
            'refreshedAt' => LocalTime::time(now()),
        ];
    }
}
