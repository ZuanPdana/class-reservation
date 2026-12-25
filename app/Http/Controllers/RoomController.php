<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\LocalTime;
use App\Services\RoomSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoomController extends Controller
{
    public function index(Request $request, RoomSchedule $schedule): View
    {
        $user = $request->user();
        $categoryIds = $user->activeCategoryIds();
        $hasCategories = $categoryIds !== [];

        $search = $request->string('q')->trim()->toString();
        $categoryId = $request->integer('kategori') ?: null;
        $location = $request->string('lokasi')->toString() ?: null;
        $capacity = $request->integer('kapasitas') ?: null;
        $date = LocalTime::parseDate($request->query('tanggal'));
        $startTime = $request->string('mulai')->toString() ?: null;
        $endTime = $request->string('selesai')->toString() ?: null;

        $rooms = ! $hasCategories ? collect() : Room::query()
            ->where('status', 'active')
            ->whereIn('category_id', $categoryIds)
            ->when($categoryId && in_array($categoryId, $categoryIds, true), fn (Builder $q) => $q->where('category_id', $categoryId))
            ->when($location, fn (Builder $q) => $q->where(function (Builder $inner) use ($location): void {
                $inner->where('building', $location)
                    ->orWhere(fn (Builder $fallback) => $fallback->whereNull('building')->where('location', $location));
            }))
            ->when($capacity, fn (Builder $q) => $q->where('capacity', '>=', $capacity))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->whereLike('name', $term)
                    ->orWhereLike('code', $term)
                    ->orWhereLike('description', $term)
                    ->orWhereLike('building', $term));
            })
            ->with([
                'category:id,name',
                'activePairing.device',
                'operatingHours' => fn ($q) => $q->where('day_of_week', $date->dayOfWeek)->orderBy('starts_at'),
                'scheduleExceptions' => fn ($q) => $q->whereDate('date', $date->toDateString()),
            ])
            ->orderBy('name')
            ->get();

        // Filter by requested interval [startTime, endTime) using Asia/Jakarta bounds when both are provided.
        if ($hasCategories && $startTime && $endTime
            && preg_match('/^\d{2}:\d{2}$/', $startTime) === 1
            && preg_match('/^\d{2}:\d{2}$/', $endTime) === 1
            && $endTime > $startTime) {
            $reqStart = LocalTime::fromInput($date->toDateString(), $startTime);
            $reqEnd = LocalTime::fromInput($date->toDateString(), $endTime);

            $busyRoomIds = Reservation::query()
                ->whereIn('room_id', $rooms->pluck('id'))
                ->notCancelled()
                ->overlapping($reqStart, $reqEnd)
                ->pluck('room_id')
                ->all();

            $rooms = $rooms->reject(fn (Room $room): bool => in_array($room->id, $busyRoomIds, true))->values();
        }

        $categories = ! $hasCategories ? collect() : Category::query()
            ->whereIn('id', $categoryIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $locations = ! $hasCategories ? collect() : Room::query()
            ->where('status', 'active')
            ->whereIn('category_id', $categoryIds)
            ->orderBy('building')
            ->get(['building', 'location'])
            ->map(fn (Room $room): ?string => $room->building ?: $room->location)
            ->filter()
            ->unique()
            ->values();

        return view('rooms.index', [
            'rooms' => $rooms,
            'hasCategories' => $hasCategories,
            'categories' => $categories,
            'locations' => $locations,
            'filters' => [
                'q' => $search,
                'kategori' => $categoryId,
                'lokasi' => $location,
                'kapasitas' => $capacity,
                'tanggal' => $date->toDateString(),
                'mulai' => $startTime,
                'selesai' => $endTime,
            ],
            'scheduleData' => $hasCategories ? $schedule->viewData($request, $user, 'tenant', null, $categoryIds) : null,
        ]);
    }

    public function availability(Request $request, Room $room): JsonResponse
    {
        abort_unless(
            $request->user()->hasActiveCategoryAccess($room->category_id) && $room->status === 'active',
            403,
            'Anda tidak memiliki akses ke ruangan ini.',
        );

        $date = LocalTime::parseDate($request->query('tanggal'));
        [$dayStart, $dayEnd] = LocalTime::dayBounds($date);

        $reservations = Reservation::query()
            ->where('room_id', $room->id)
            ->notCancelled()
            ->overlapping($dayStart, $dayEnd)
            ->get(['starts_at', 'ends_at']);

        // Never expose other users' names, references, or codes.
        return response()->json([
            'room_id' => $room->id,
            'date' => $date->toDateString(),
            'timezone' => LocalTime::TIMEZONE,
            'occupied' => $reservations->map(fn (Reservation $reservation): array => [
                'start' => $reservation->starts_at->toIso8601String(),
                'end' => $reservation->ends_at->toIso8601String(),
            ])->values(),
        ]);
    }
}
