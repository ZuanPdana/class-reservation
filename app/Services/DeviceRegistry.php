<?php

namespace App\Services;

use App\Models\AccessCommand;
use App\Models\Device;
use App\Models\Room;
use App\Models\RoomPairing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pairing, deactivation and credential changes. None of these publish a command,
 * so an Admin change can never unlock a door.
 */
class DeviceRegistry
{
    /**
     * What a pairing would replace.
     *
     * @return array{previousRoom: Room|null, replacedDevice: Device|null, pendingCommands: int}
     */
    public function impact(Device $device, Room $room): array
    {
        $previousRoom = $device->activePairing()->with('room')->first()?->room;
        $replacedDevice = $room->activePairing()->with('device')->first()?->device;

        $previousRoom = $previousRoom?->id === $room->id ? null : $previousRoom;
        $replacedDevice = $replacedDevice?->id === $device->id ? null : $replacedDevice;
        $affected = array_filter([$previousRoom || $replacedDevice ? $device->id : null, $replacedDevice?->id]);

        return [
            'previousRoom' => $previousRoom,
            'replacedDevice' => $replacedDevice,
            'pendingCommands' => $this->pendingCommands($affected)->count(),
        ];
    }

    /**
     * Ends any active pairing of either side, then pairs them: one active device
     * per room and one active room per device. History rows are kept.
     *
     * @return int Number of pending commands invalidated.
     */
    public function pair(Device $device, Room $room): int
    {
        return DB::transaction(function () use ($device, $room): int {
            $this->lock('rooms', $room->id);
            $this->lock('devices', $device->id);

            if (! Device::query()->whereKey($device->id)->value('is_active')) {
                throw ValidationException::withMessages(['perangkat' => 'Aktifkan perangkat sebelum memasangkannya.']);
            }

            $active = RoomPairing::query()
                ->whereNull('unpaired_at')
                ->where(fn ($query) => $query->where('device_id', $device->id)->orWhere('room_id', $room->id))
                ->get();

            if ($active->contains(fn (RoomPairing $pairing): bool => $pairing->device_id === $device->id && $pairing->room_id === $room->id)) {
                return 0;
            }

            $revision = (int) RoomPairing::query()
                ->where('device_id', $device->id)
                ->orWhere('room_id', $room->id)
                ->max('pairing_revision');
            RoomPairing::query()->whereKey($active->modelKeys())->update(['unpaired_at' => now('UTC')]);
            RoomPairing::create([
                'room_id' => $room->id,
                'device_id' => $device->id,
                'pairing_revision' => $revision + 1,
                'paired_at' => now('UTC'),
            ]);

            return $this->invalidate([$device->id, ...$active->pluck('device_id')->all()], 'Pasangan perangkat berubah');
        });
    }

    public function unpair(Device $device): int
    {
        return DB::transaction(function () use ($device): int {
            $this->lock('devices', $device->id);
            $device->pairings()->whereNull('unpaired_at')->update(['unpaired_at' => now('UTC')]);

            return $this->invalidate([$device->id], 'Pasangan perangkat dilepas');
        });
    }

    public function deactivate(Device $device): int
    {
        return DB::transaction(function () use ($device): int {
            $invalidated = $this->unpair($device);
            $device->update(['is_active' => false, 'status' => 'offline']);

            return $invalidated;
        });
    }

    public function delete(Device $device, User $actor, ActivityLogger $logger): void
    {
        DB::transaction(function () use ($device, $actor, $logger): void {
            $current = Device::query()->lockForUpdate()->findOrFail($device->id);
            $invalidated = $this->deactivate($current);
            $current->update(['mqtt_password_encrypted' => null]);
            $current->delete();
            $logger->record($actor, 'device.deleted', $current->name.' ('.$current->device_id.')', $current,
                properties: ['invalidated_commands' => $invalidated]);
        });
    }

    public function activate(Device $device): void
    {
        $device->update(['is_active' => true]);
    }

    public function generateCredential(Device $device): bool
    {
        return DB::transaction(function () use ($device): bool {
            $current = Device::query()->lockForUpdate()->findOrFail($device->id);
            if (! $current->is_active || $current->getRawOriginal('mqtt_password_encrypted') !== null) {
                return false;
            }

            return $current->update(['mqtt_password_encrypted' => Str::password(32, symbols: false)]);
        });
    }

    public function rotateCredential(Device $device): string
    {
        return DB::transaction(function () use ($device): string {
            $password = Str::password(32, symbols: false);
            $device->update(['mqtt_password_encrypted' => $password]);
            $this->invalidate([$device->id], 'Kredensial perangkat dirotasi');

            return $password;
        });
    }

    private function lock(string $table, int $id): void
    {
        DB::table($table)->where('id', $id)->update(['updated_at' => DB::raw('updated_at')]);
    }

    /**
     * @param  array<int, int>  $deviceIds
     */
    private function invalidate(array $deviceIds, string $reason): int
    {
        return $this->pendingCommands($deviceIds)->update(['status' => 'invalidated', 'reason' => $reason]);
    }

    /**
     * @param  array<int, int>  $deviceIds
     */
    private function pendingCommands(array $deviceIds): Builder
    {
        return AccessCommand::query()
            ->whereIn('device_id', $deviceIds)
            ->whereIn('status', AccessCommand::PENDING_STATUSES);
    }
}
