<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\RoomIncident;
use App\Services\ManagerDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardDataController extends Controller
{
    public function __invoke(Request $request, ManagerDashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        $data = $dashboard->viewData($request, $user, includeDoorRooms: false);
        $roomIds = $user->managedRooms()->pluck('rooms.id');

        return response()->json([
            'refreshedAt' => $data['refreshedAt'],
            'regions' => [
                'metrics' => view('manager.dashboard.metrics', $data)->render(),
                'schedule' => view('admin.schedule.board', $data)->render(),
                'queue' => view('admin.dashboard.queue', $data)->render(),
                'activity' => view('manager.dashboard.activity', $data)->render(),
            ],
            'badges' => [
                'reports' => Report::query()->where('recipient_id', $user->id)->where('status', 'Baru')->count(),
                'doors' => RoomIncident::query()->whereIn('room_id', $roomIds)->where('status', 'open')->count(),
                'notifications' => $user->unreadNotifications()->count(),
            ],
        ]);
    }
}
