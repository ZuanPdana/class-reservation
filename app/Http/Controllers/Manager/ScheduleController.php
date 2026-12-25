<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Services\RoomSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(Request $request, RoomSchedule $schedule): View
    {
        $user = $request->user();
        $roomIds = $user->managedRooms()->pluck('rooms.id')->map(fn ($id): int => (int) $id)->all();
        $categoryIds = $user->managedCategories()->pluck('categories.id')->map(fn ($id): int => (int) $id)->all();

        return view('manager.schedule.index', $schedule->viewData($request, $user, 'manager', $roomIds, $categoryIds ?: null));
    }

    public function fragment(Request $request, RoomSchedule $schedule): JsonResponse
    {
        $user = $request->user();
        $roomIds = $user->managedRooms()->pluck('rooms.id')->map(fn ($id): int => (int) $id)->all();
        $categoryIds = $user->managedCategories()->pluck('categories.id')->map(fn ($id): int => (int) $id)->all();

        return response()->json([
            'html' => view('admin.schedule.frame', $schedule->viewData($request, $user, 'manager', $roomIds, $categoryIds ?: null))->render(),
        ]);
    }
}
