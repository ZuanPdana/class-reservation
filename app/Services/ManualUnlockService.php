<?php

namespace App\Services;

use App\Contracts\MqttTransport;
use App\Models\AccessCommand;
use App\Models\AccessLog;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dispatches authorized manual door commands through Laravel's MQTT service.
 * Tracks broker delivery and device acknowledgment separately from Hall sensor state.
 */
class ManualUnlockService
{
    public const COMMAND_TTL_SECONDS = 5;

    public const COOLDOWN_SECONDS = 5;

    public function __construct(
        private MqttTransport $transport,
        private ActivityLogger $logger,
    ) {}

    public function unlock(User $actor, Room $room, string $reason): AccessCommand
    {
        return $this->command($actor, $room, 'unlock', $reason);
    }

    public function command(User $actor, Room $room, string $action, string $reason): AccessCommand
    {
        if (! in_array($action, ['unlock', 'lock'], true)) {
            throw ValidationException::withMessages(['buka_kunci' => 'Tindakan tidak valid.']);
        }

        $lock = Cache::lock('manual-unlock-room-'.$room->id, 10);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'buka_kunci' => 'Perintah buka kunci sebelumnya sedang diproses. Tunggu beberapa saat.',
            ]);
        }

        try {
            $now = CarbonImmutable::now('UTC');
            $freshActor = $actor->fresh();
            if (! $freshActor) {
                abort(403);
            }
            Gate::forUser($freshActor)->authorize('controlLock', $room);

            $pairing = $room->activePairing()->with('device')->first();
            $device = $pairing?->device;

            if (! $pairing || ! $device || ! $device->is_active) {
                $this->audit($freshActor, $room, $device?->id, 'rejected', 'Perangkat belum dipasangkan atau nonaktif.', $action);
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Ruangan belum memiliki perangkat aktif yang terpasang.',
                ]);
            }

            if (! $device->isConnected()) {
                $this->audit($freshActor, $room, $device->id, 'rejected', 'Perangkat sedang terputus atau data usang.', $action);
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Perangkat sedang terputus. Perintah buka kunci ditolak.',
                ]);
            }

            if ($action === 'lock' && ! $device->supportsManualLock()) {
                $this->audit($freshActor, $room, $device->id, 'rejected', 'Firmware belum dikonfirmasi mendukung perintah kunci.', $action);
                throw ValidationException::withMessages(['buka_kunci' => 'Perintah kunci belum didukung firmware perangkat.']);
            }

            if ($action === 'lock' && ! $device->hasFreshClosedDoorReading()) {
                $this->audit($freshActor, $room, $device->id, 'rejected', 'Pintu terbuka atau pembacaan sensor usang.', $action);
                throw ValidationException::withMessages(['buka_kunci' => 'Pintu harus tertutup dengan data sensor terbaru sebelum dikunci.']);
            }

            $recent = AccessCommand::query()->where('room_id', $room->id)->where(function ($query) use ($now): void {
                $query->where('issued_at', '>', $now->subSeconds(self::COOLDOWN_SECONDS))
                    ->orWhere(function ($pending) use ($now): void {
                        $pending->whereIn('status', AccessCommand::PENDING_STATUSES)->where('expires_at', '>', $now);
                    });
            })->exists();
            if ($recent) {
                throw ValidationException::withMessages(['buka_kunci' => 'Perintah sebelumnya masih diproses atau dalam masa tunggu.']);
            }

            $expiresAt = $now->addSeconds(self::COMMAND_TTL_SECONDS);
            $command = AccessCommand::create([
                'command_id' => (string) Str::uuid(),
                'room_id' => $room->id,
                'device_id' => $device->id,
                'actor_id' => $freshActor->id,
                'action' => $action,
                'pairing_revision' => $pairing->pairing_revision,
                'status' => 'waiting',
                'reason' => $reason,
                'issued_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            if ($command->expires_at->lte(CarbonImmutable::now('UTC'))) {
                $command->update(['status' => 'invalidated', 'broker_outcome' => 'failed', 'ack_status' => 'timeout']);
                $this->audit($freshActor, $room, $device->id, 'expired', 'Perintah kedaluwarsa sebelum dikirim.', $action, $command->command_id);
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Perintah kedaluwarsa sebelum dikirim. Silakan coba lagi.',
                ]);
            }

            $topic = 'rooms/v1/devices/'.$device->device_id.'/command';
            $payload = [
                'command_id' => $command->command_id,
                'action' => $action,
                'pairing_revision' => $pairing->pairing_revision,
                'issued_at' => $command->issued_at->toIso8601ZuluString(),
                'expires_at' => $command->expires_at->toIso8601ZuluString(),
            ];

            try {
                $this->transport->publish($topic, $payload);
            } catch (Throwable $exception) {
                Log::warning('Gagal mengirim perintah pintu MQTT.', ['error' => $exception::class, 'command_id' => $command->command_id]);
                $failed = AccessCommand::query()->whereKey($command->id)->where('status', 'waiting')
                    ->whereNull('ack_status')->update([
                        'status' => 'failed',
                        'broker_outcome' => 'failed',
                        'ack_reason' => 'Hasil pengiriman ke broker MQTT tidak pasti.',
                    ]);
                if (! $failed) {
                    return $command->fresh();
                }
                $this->audit($freshActor, $room, $device->id, 'failed', 'Gagal kirim ke broker: '.$reason, $action, $command->command_id);
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Hasil pengiriman tidak pasti. Periksa status perangkat sebelum mencoba lagi.',
                ]);
            }

            AccessCommand::query()->whereKey($command->id)->where('status', 'waiting')->update(['status' => 'published']);
            AccessCommand::query()->whereKey($command->id)->update([
                'broker_outcome' => 'published',
                'published_at' => CarbonImmutable::now('UTC'),
            ]);
            $this->audit($freshActor, $room, $device->id, 'published', 'Terkirim ke broker: '.$reason, $action, $command->command_id);

            return $command->fresh();
        } finally {
            $lock->release();
        }
    }

    private function audit(User $actor, Room $room, ?int $deviceId, string $decision, string $reason, string $action = 'unlock', ?string $commandId = null): void
    {
        AccessLog::create([
            'room_id' => $room->id,
            'device_id' => $deviceId,
            'actor_id' => $actor->id,
            'event_type' => 'manual_'.$action,
            'decision' => $decision,
            'reason' => $reason,
            'request_id' => $commandId,
            'occurred_at' => CarbonImmutable::now('UTC'),
        ]);

        $this->logger->record(
            $actor,
            'door.manual_'.$action,
            $room->name.' ('.$room->code.')',
            $room,
            $decision === 'published' ? 'Menunggu' : 'Gagal',
            $reason,
            ['actor_role' => $actor->role, 'device_id' => $deviceId, 'action' => $action, 'result' => $decision, 'command_id' => $commandId],
        );
    }
}
