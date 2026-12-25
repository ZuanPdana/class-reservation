<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\AdminDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Returns the live regions of the dashboard for polling. */
class DashboardDataController extends Controller
{
    public function __invoke(Request $request, AdminDashboard $dashboard): JsonResponse
    {
        $data = $dashboard->viewData($request, includeDoorRooms: false);

        return response()->json([
            'refreshedAt' => $data['refreshedAt'],
            'regions' => [
                'metrics' => view('admin.dashboard.metrics', $data)->render(),
                'schedule' => view('admin.schedule.board', $data)->render(),
                'queue' => view('admin.dashboard.queue', $data)->render(),
                'trend' => view('admin.dashboard.trend', $data)->render(),
                'activity' => view('admin.dashboard.activity', $data)->render(),
            ],
            'badges' => [
                'reports' => Report::query()->addressedToAdmin()->where('status', 'Baru')->count(),
                'notifications' => $request->user()->unreadNotifications()->count(),
            ],
        ]);
    }
}
