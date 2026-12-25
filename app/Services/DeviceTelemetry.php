<?php

namespace App\Services;

use App\Models\AccessCommand;
use App\Models\AccessLog;
use App\Models\Device;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomIncident;
use App\Notifications\ManagerAlert;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Applies device presence, sensor events and command acknowledgments from the broker.
 * Creates/resolves door-left-open incidents while ignoring duplicate or out-of-order events.
 */
class DeviceTelemetry
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function presence(string $deviceId, array $payload): void
    {
        $device = $this->enabledDevice($deviceId);
        if (! $device) {
            return;
        }

        if (($payload['state'] ?? null) === 'offline') {
            if ($device->status === 'online') {
                $device->markDisconnected();
            }

            return;
        }

        if (($payload['state'] ?? null) !== 'online') {
            return;
        }

        // A retained message may carry an old heartbeat, so never treat it as newer than it is.
        $heartbeat = $this->timestamp($payload['heartbeat_at'] ?? null) ?? CarbonImmutable::now('UTC');
        if ($device->last_heartbeat_at !== null && $heartbeat->lt($device->last_heartbeat_at)) {
            return;
        }

        $device->update(['status' => 'online', 'last_heartbeat_at' => $heartbeat]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function sensor(string $deviceId, array $payload): void
    {
        $device = $this->enabledDevice($deviceId);
        $state = $payload['sensor_change'] ?? null;
        $observedAt = $this->timestamp($payload['observed_at'] ?? null);
        $eventId = isset($payload['event_id']) && is_string($payload['event_id']) ? trim($payload['event_id']) : null;
        $eventType = isset($payload['event_type']) && is_string($payload['event_type']) ? $payload['event_type'] : null;

        if (! $device || ! in_array($state, ['open', 'closed'], true) || ! $observedAt) {
            return;
        }

        // Ignore duplicate event IDs.
        if ($eventId !== null && $eventId !== '' && AccessLog::query()->where('device_id', $device->id)->where('request_id', $eventId)->exists()) {
            return;
        }

        // Ignore out-of-order observations older than or equal to the stored reading.
        if ($device->last_sensor_at !== null && $observedAt->lte($device->last_sensor_at)) {
            return;
        }

        $previousState = $device->door_state;
        $device->update(['door_state' => $state, 'last_sensor_at' => $observedAt]);

        $room = $device->activePairing()->with('room.managers')->first()?->room;
        if (! $room) {
            return;
        }

        AccessLog::create([
            'room_id' => $room->id,
            'device_id' => $device->id,
            'event_type' => $state === 'open' ? 'sensor_open' : 'sensor_closed',
            'decision' => $state,
            'reason' => $eventType === 'door_left_open' ? 'Pintu terdeteksi belum ditutup.' : ($state === 'open' ? 'Sensor Hall: pintu terbuka.' : 'Sensor Hall: pintu tertutup.'),
            'request_id' => $eventId ?: null,
            'occurred_at' => $observedAt,
        ]);

        if ($state === 'closed') {
            $this->resolveOpenIncidents($room->id, $device->id, $observedAt, $eventId);

            return;
        }

        $this->maybeOpenDoorIncident($room, $device, $observedAt, $eventType, $previousState);
    }

    /**
     * Records device acknowledgment separately from broker delivery and Hall sensor readings.
     *
     * @param  array<string, mixed>  $payload
     */
    public function ack(string $deviceId, array $payload): void
    {
        $device = $this->enabledDevice($deviceId);
        $commandId = isset($payload['command_id']) && is_string($payload['command_id']) ? trim($payload['command_id']) : '';

        if (! $device || $commandId === '') {
            return;
        }

        $command = AccessCommand::query()
            ->where('command_id', $commandId)
            ->where('device_id', $device->id)
            ->first();

        if (! $command) {
            return;
        }

        $ackStatus = match (true) {
            (bool) ($payload['executed'] ?? false) => 'executed',
            (bool) ($payload['accepted'] ?? false) => 'accepted',
            (bool) ($payload['rejected'] ?? false) => 'rejected',
            (bool) ($payload['failed'] ?? false) => 'failed',
            default => null,
        };

        if ($ackStatus === null) {
            return;
        }

        $reason = isset($payload['reason']) && is_string($payload['reason']) ? $payload['reason'] : null;
        $command->update([
            'status' => in_array($ackStatus, ['executed', 'accepted'], true) ? 'acknowledged' : 'failed',
            'ack_status' => $ackStatus,
            'ack_reason' => $reason,
            'acknowledged_at' => CarbonImmutable::now('UTC'),
        ]);

        AccessLog::create([
            'room_id' => $command->room_id,
            'device_id' => $device->id,
            'actor_id' => $command->actor_id,
            'event_type' => 'device_ack',
            'decision' => $ackStatus,
            'reason' => $reason ?? 'Konfirmasi perangkat: '.$ackStatus.'.',
            'request_id' => $command->command_id,
            'occurred_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    private function maybeOpenDoorIncident(
        Room $room,
        Device $device,
        CarbonImmutable $observedAt,
        ?string $eventType,
        ?string $previousState,
    ): void {
        // Deduplicate: keep at most one open door_left_open incident per room.
        $existing = RoomIncident::query()
            ->where('room_id', $room->id)
            ->where('type', 'door_left_open')
            ->where('status', 'open')
            ->first();

        if ($existing) {
            $existing->update(['last_event_at' => $observedAt]);

            return;
        }

        $grace = (int) $room->door_grace_seconds;
        $endedReservation = Reservation::query()
            ->where('room_id', $room->id)
            ->where('status', 'confirmed')
            ->where('ends_at', '<=', $observedAt)
            ->latest('ends_at')
            ->first();

        // Distinguish continuous opening across adjacent bookings vs. a fresh opening in the next slot.
        $ongoingReservation = Reservation::query()
            ->where('room_id', $room->id)
            ->ongoing($observedAt)
            ->first();

        $isContinuousAcrossAdjacent = $ongoingReservation !== null
            && $endedReservation !== null
            && $endedReservation->ends_at->equalTo($ongoingReservation->starts_at)
            && $previousState === 'open';

        $pastGrace = $endedReservation !== null
            && $observedAt->gte($endedReservation->ends_at->addSeconds($grace));

        $shouldOpen = $eventType === 'door_left_open'
            || ($pastGrace && ($ongoingReservation === null || $isContinuousAcrossAdjacent));

        if (! $shouldOpen) {
            return;
        }

        $incident = RoomIncident::create([
            'room_id' => $room->id,
            'reservation_id' => $endedReservation?->id,
            'type' => 'door_left_open',
            'status' => 'open',
            'opened_at' => $observedAt,
            'slot_ends_at' => $endedReservation?->ends_at,
            'last_event_at' => $observedAt,
            'description' => $isContinuousAcrossAdjacent
                ? 'Pintu terus terbuka melewati akhir jadwal sebelumnya menuju jadwal berikutnya.'
                : 'Pintu belum ditutup melewati masa tenggang '.$grace.' detik.',
        ]);

        AccessLog::create([
            'room_id' => $room->id,
            'reservation_id' => $endedReservation?->id,
            'device_id' => $device->id,
            'event_type' => 'incident_opened',
            'decision' => 'open',
            'reason' => 'Pintu belum ditutup di '.$room->name.'.',
            'occurred_at' => $observedAt,
        ]);

        $managers = $room->managers->where('is_active', true);
        foreach ($managers as $manager) {
            rescue(fn () => $manager->notify(new ManagerAlert(
                'Pintu belum ditutup · '.$room->name,
                $incident->description,
                route('manager.doors.index', ['ruang' => $room->id], false),
            )));
        }
    }

    private function resolveOpenIncidents(int $roomId, int $deviceId, CarbonImmutable $observedAt, ?string $eventId): void
    {
        $incidents = RoomIncident::query()
            ->where('room_id', $roomId)
            ->where('type', 'door_left_open')
            ->where('status', 'open')
            ->get();

        foreach ($incidents as $incident) {
            $incident->update([
                'status' => 'resolved',
                'resolved_at' => $observedAt,
                'last_event_at' => $observedAt,
                'resolved_event_id' => $eventId ?: null,
            ]);

            AccessLog::create([
                'room_id' => $roomId,
                'reservation_id' => $incident->reservation_id,
                'device_id' => $deviceId,
                'event_type' => 'incident_resolved',
                'decision' => 'resolved',
                'reason' => 'Insiden selesai karena sensor melaporkan pintu tertutup.',
                'request_id' => $eventId ?: null,
                'occurred_at' => $observedAt,
            ]);
        }
    }

    private function enabledDevice(string $deviceId): ?Device
    {
        return Device::query()->where('device_id', $deviceId)->where('is_active', true)->first();
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc()->min(CarbonImmutable::now('UTC'));
        } catch (Throwable) {
            return null;
        }
    }
}
