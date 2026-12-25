<?php

namespace App\Http\Controllers;

use App\Models\AccessCommand;
use App\Models\Room;
use App\Services\LocalTime;
use App\Services\ManualUnlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ManualDoorController extends Controller
{
    public function status(Room $room): JsonResponse
    {
        $pairing = $room->activePairing()->with('device')->first();
        $device = $pairing?->device;
        $command = $pairing ? AccessCommand::query()->where('room_id', $room->id)
            ->where('device_id', $pairing->device_id)->where('pairing_revision', $pairing->pairing_revision)
            ->latest('issued_at')->latest('id')->first() : null;
        $busy = $command && ($command->issued_at->gt(now('UTC')->subSeconds(ManualUnlockService::COOLDOWN_SECONDS))
            || (in_array($command->status, AccessCommand::PENDING_STATUSES, true) && $command->expires_at->isFuture()));

        return response()->json([
            'connected' => $device?->isConnected() ?? false,
            'connectivity' => $device?->connectivityLabel() ?? 'Belum Dipasangkan',
            'door' => $device?->doorStateLabel() ?? 'Status Tidak Diketahui',
            'sensor_at' => $device?->last_sensor_at ? LocalTime::dateTime($device->last_sensor_at) : 'Belum ada data',
            'lock_supported' => $device?->supportsManualLock() ?? false,
            'can_lock' => $device?->hasFreshClosedDoorReading() ?? false,
            'busy' => (bool) $busy,
            'command' => $command ? [
                'id' => $command->command_id,
                'action' => $command->action,
                'result' => $command->ackLabel(),
                'ack_status' => $command->ack_status,
                'status' => $command->status,
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Room $room, ManualUnlockService $service): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['unlock', 'lock'])],
            'alasan' => ['required', 'string', 'max:500'],
        ]);

        $command = $service->command($request->user(), $room, $validated['action'], $validated['alasan']);

        return response()->json([
            'command_id' => $command->command_id,
            'message' => 'Perintah dikirim ke broker. Menunggu konfirmasi perangkat.',
        ], 202);
    }
}
