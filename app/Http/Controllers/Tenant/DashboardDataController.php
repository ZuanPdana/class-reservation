<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\TenantDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardDataController extends Controller
{
    public function __invoke(Request $request, TenantDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        $data = $dashboard->viewData($request, $user, includeDoorRooms: false);

        return response()->json([
            'refreshedAt' => $data['refreshedAt'],
            'regions' => [
                'featured' => view('tenant.dashboard.featured', $data)->render(),
                'schedule' => view('admin.schedule.board', $data)->render(),
                'my-reservations' => view('tenant.dashboard.reservations', $data)->render(),
            ],
            'badges' => [
                'notifications' => $user->unreadNotifications()->count(),
            ],
        ]);
    }
}
