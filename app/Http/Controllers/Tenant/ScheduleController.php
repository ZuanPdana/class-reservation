<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\RoomSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function fragment(Request $request, RoomSchedule $schedule): JsonResponse
    {
        $user = $request->user();
        $categoryIds = $user->activeCategoryIds();

        return response()->json([
            'html' => view('admin.schedule.frame', $schedule->viewData($request, $user, 'tenant', null, $categoryIds))->render(),
        ]);
    }
}
