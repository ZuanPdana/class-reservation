<?php

namespace App\Services;

use App\Models\AccessLog;
use App\Models\Device;
use App\Models\Report;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomIncident;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Scoped data builder for the Pengelola dashboard.
 * Every count and item is restricted strictly to the manager's assigned rooms and reports.
 */
class ManagerDashboard
{
    public function __construct(private RoomSchedule $schedule) {}

    /**
     * @return array<string, mixed>
     */
    public function viewData(Request $request, User $manager, bool $includeDoorRooms = true): array
    {
        $roomIds = $manager->managedRooms()->pluck('rooms.id')->map(fn ($id): int => (int) $id)->all();
        $categoryIds = $manager->managedCategories()->pluck('categories.id')->map(fn ($id): int => (int) $id)->all();

        return [
            ...$this->schedule->viewData($request, $manager, 'manager', $roomIds, $categoryIds ?: null),
            'doorRooms' => $includeDoorRooms ? Room::query()->whereIn('id', $roomIds)
                ->with('activePairing.device')
                ->orderBy('name')
                ->get() : collect(),
            'metrics' => $this->metrics($manager, $roomIds),
            'queue' => $this->actionQueue($manager, $roomIds),
            'activity' => rescue(fn () => AccessLog::query()
                ->whereIn('room_id', $roomIds)
                ->with(['room:id,name,code', 'actor:id,name', 'device:id,name'])
                ->latest('occurred_at')
                ->latest('id')
                ->limit(6)
                ->get()),
            'refreshedAt' => LocalTime::time(now()),
        ];
    }

    /**
     * @param  array<int, int>  $roomIds
     * @return array{rooms: int, today: int, ongoing: int, doorAlerts: int}
     */
    public function metrics(User $manager, array $roomIds): array
    {
        [$dayStart, $dayEnd] = LocalTime::dayBounds(LocalTime::now());

        return [
            'rooms' => count($roomIds),
            'today' => $roomIds === [] ? 0 : Reservation::query()
                ->whereIn('room_id', $roomIds)
                ->countable()
                ->overlapping($dayStart, $dayEnd)
                ->count(),
            'ongoing' => $roomIds === [] ? 0 : Reservation::query()
                ->whereIn('room_id', $roomIds)
                ->ongoing()
                ->count(),
            'doorAlerts' => $roomIds === [] ? 0 : RoomIncident::query()
                ->whereIn('room_id', $roomIds)
                ->where('status', 'open')
                ->count(),
        ];
    }

    /**
     * Prioritizes open-door incidents, devices with stale data during upcoming use,
     * and new reports addressed to this manager.
     *
     * @param  array<int, int>  $roomIds
     * @return array<int, array<string, mixed>>
     */
    public function actionQueue(User $manager, array $roomIds): array
    {
        $items = [];

        if ($roomIds !== []) {
            $incidents = RoomIncident::query()
                ->whereIn('room_id', $roomIds)
                ->where('status', 'open')
                ->with(['room:id,name,code', 'reservation:id,ends_at'])
                ->oldest('opened_at')
                ->get();

            foreach ($incidents as $incident) {
                $room = $incident->room;
                $slotEnd = $incident->slot_ends_at ?? $incident->reservation?->ends_at;
                $items[] = [
                    'tone' => 'danger',
                    'icon' => 'door',
                    'title' => 'Pintu belum ditutup · '.$room->name,
                    'detail' => ($slotEnd ? 'Akhir slot '.LocalTime::time($slotEnd).' WIB · ' : '').'Berlangsung '.$incident->elapsedLabel().'.',
                    'time' => $incident->opened_at,
                    'url' => route('manager.doors.index', ['ruang' => $room->id]),
                    'action' => 'Pantau pintu',
                ];
            }

            $upcoming = fn ($query) => $query->countable()->overlapping(now(), now()->addDay())->orderBy('starts_at');
            $offlineDevices = Device::query()
                ->disconnected()
                ->whereHas('activePairing', fn ($q) => $q->whereIn('room_id', $roomIds))
                ->whereHas('activePairing.room.reservations', $upcoming)
                ->with(['activePairing.room.reservations' => $upcoming])
                ->get();

            foreach ($offlineDevices as $device) {
                $room = $device->activePairing->room;
                $next = $room->reservations->first();
                $items[] = [
                    'tone' => 'danger',
                    'icon' => 'wifi-off',
                    'title' => 'Data perangkat usang/terputus · '.$room->name,
                    'detail' => $device->connectivityLabel().' · reservasi '.LocalTime::range($next->starts_at, $next->ends_at),
                    'time' => $device->last_heartbeat_at,
                    'url' => route('manager.doors.index', ['ruang' => $room->id]),
                    'action' => 'Periksa status pintu',
                ];
            }

            $unpairedActiveRooms = Room::query()
                ->whereIn('id', $roomIds)
                ->where('status', 'active')
                ->whereDoesntHave('activePairing')
                ->orderBy('name')
                ->limit(3)
                ->get(['id', 'name', 'code']);

            foreach ($unpairedActiveRooms as $room) {
                $items[] = [
                    'tone' => 'neutral',
                    'icon' => 'chip',
                    'title' => 'Belum ada perangkat · '.$room->name,
                    'detail' => 'Hubungi Admin untuk memasangkan perangkat IoT.',
                    'time' => null,
                    'url' => route('manager.rooms.edit', $room),
                    'action' => 'Lihat detail ruang',
                ];
            }
        }

        $reports = Report::query()
            ->where('recipient_id', $manager->id)
            ->unresolved()
            ->with('submitter:id,name')
            ->oldest()
            ->limit(4)
            ->get();

        foreach ($reports as $report) {
            $items[] = [
                'tone' => 'warning',
                'icon' => 'inbox',
                'title' => $report->subject,
                'detail' => $report->number().' · '.$report->status.' · '.$report->submitter->name,
                'time' => $report->created_at,
                'url' => route('manager.reports.show', $report),
                'action' => 'Tanggapi laporan',
            ];
        }

        return $items;
    }
}
