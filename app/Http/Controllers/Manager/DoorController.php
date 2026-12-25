<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\AccessCommand;
use App\Models\Room;
use App\Models\RoomIncident;
use App\Services\ManualUnlockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DoorController extends Controller
{
    public function index(Request $request): View
    {
        $manager = $request->user();
        $roomIds = $manager->managedRooms()->pluck('rooms.id')->all();
        $focusRoomId = $request->integer('ruang') ?: null;
        $now = now('UTC');

        $rooms = Room::query()
            ->whereIn('id', $roomIds)
            ->when($focusRoomId && in_array($focusRoomId, $roomIds, true), fn ($q) => $q->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$focusRoomId]))
            ->with([
                'category:id,name',
                'activePairing.device',
                'reservations' => fn ($q) => $q->ongoing($now)->with('owner:id,name'),
                'incidents' => fn ($q) => $q->where('status', 'open')->with('reservation:id,reference,ends_at')->latest('opened_at'),
            ])
            ->orderBy('name')
            ->get();

        $latestCommands = $roomIds === [] ? collect() : AccessCommand::query()
            ->whereIn('room_id', $roomIds)
            ->where('action', 'unlock')
            ->with('actor:id,name')
            ->latest('issued_at')
            ->latest('id')
            ->get()
            ->groupBy('room_id')
            ->map->first();

        $resolvedIncidents = $roomIds === [] ? collect() : RoomIncident::query()
            ->whereIn('room_id', $roomIds)
            ->where('status', 'resolved')
            ->with('room:id,name,code')
            ->latest('resolved_at')
            ->limit(10)
            ->get();

        return view('manager.doors.index', [
            'rooms' => $rooms,
            'focusRoomId' => $focusRoomId,
            'latestCommands' => $latestCommands,
            'resolvedIncidents' => $resolvedIncidents,
        ]);
    }

    public function unlock(Request $request, Room $room, ManualUnlockService $unlockService): RedirectResponse
    {
        Gate::authorize('controlLock', $room);

        $validated = $request->validate([
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'alasan.required' => 'Alasan buka kunci manual wajib diisi.',
            'alasan.max' => 'Alasan maksimal 500 karakter.',
        ]);

        $command = $unlockService->unlock($request->user(), $room, $validated['alasan']);

        return back()->with(
            'sukses',
            'Perintah buka kunci (ID: '.substr($command->command_id, 0, 8).') terkirim ke broker MQTT. Menunggu konfirmasi perangkat.',
        );
    }
}
