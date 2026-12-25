<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RoomSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(Request $request, RoomSchedule $schedule): View
    {
        return view('admin.schedule.index', $schedule->viewData($request));
    }

    public function fragment(Request $request, RoomSchedule $schedule): JsonResponse
    {
        return response()->json([
            'html' => view('admin.schedule.frame', $schedule->viewData($request))->render(),
        ]);
    }
}
