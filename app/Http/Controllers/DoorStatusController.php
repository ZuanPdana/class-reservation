<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DoorStatusController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['Admin', 'Pengelola', 'Penyewa'], true), 403);

        $rooms = Room::query()
            ->when($user->role === 'Pengelola', fn ($query) => $query->whereIn('id', $user->managedRooms()->select('rooms.id')))
            ->when($user->role === 'Penyewa', fn ($query) => $query
                ->where('status', 'active')
                ->whereIn('category_id', $user->activeCategoryIds()))
            ->with('activePairing.device')
            ->when($user->role === 'Pengelola', fn ($query) => $query->with(['incidents' => fn ($incidents) => $incidents->where('status', 'open')->latest('opened_at')]))
            ->orderBy('name')
            ->get();
        $showIncidents = $user->role === 'Pengelola';

        return view('components.door-status-list', compact('rooms', 'showIncidents'));
    }

    public function room(Request $request, Room $room): View
    {
        $user = $request->user();
        $allowed = match ($user->role) {
            'Admin' => true,
            'Pengelola' => $user->managesRoom($room),
            'Penyewa' => $room->status === 'active' && $user->hasActiveCategoryAccess($room->category_id),
            default => false,
        };

        abort_unless($allowed, 404);

        return view('rooms.door-status', [
            'room' => $room->load('activePairing.device'),
        ]);
    }

    public function device(Device $device): View
    {
        return view('components.door-status-reading', compact('device'));
    }
}
