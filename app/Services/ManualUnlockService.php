<?php

namespace App\Services;

use App\Contracts\MqttTransport;
use App\Models\AccessCommand;
use App\Models\AccessLog;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dispatches authorized manual unlock commands through Laravel's MQTT service.
 * Tracks broker delivery and device acknowledgment separately from Hall sensor state.
 */
class ManualUnlockService
{
    public const COMMAND_TTL_SECONDS = 5;

    public function __construct(
        private MqttTransport $transport,
        private ActivityLogger $logger,
    ) {}

    public function unlock(User $actor, Room $room, string $reason): AccessCommand
    {
        $lock = Cache::lock('manual-unlock-room-'.$room->id, 5);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'buka_kunci' => 'Perintah buka kunci sebelumnya sedang diproses. Tunggu beberapa saat.',
            ]);
        }

        try {
            $now = CarbonImmutable::now('UTC');
            $freshActor = $actor->fresh();
            if (! $freshActor || ! $freshActor->is_active || ! $freshActor->isManager() || ! $freshActor->managesRoom($room)) {
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Anda tidak berwenang membuka kunci ruangan ini.',
                ]);
            }

            $pairing = $room->activePairing()->with('device')->first();
            $device = $pairing?->device;

            if (! $pairing || ! $device || ! $device->is_active) {
                $this->audit($freshActor, $room, null, 'rejected', 'Perangkat belum dipasangkan atau nonaktif.');
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Ruangan belum memiliki perangkat aktif yang terpasang.',
                ]);
            }

            if (! $device->isConnected()) {
                $this->audit($freshActor, $room, $device->id, 'rejected', 'Perangkat sedang terputus atau data usang.');
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Perangkat sedang terputus. Perintah buka kunci ditolak.',
                ]);
            }

            $expiresAt = $now->addSeconds(self::COMMAND_TTL_SECONDS);
            $command = AccessCommand::create([
                'command_id' => (string) Str::uuid(),
                'room_id' => $room->id,
                'device_id' => $device->id,
                'actor_id' => $freshActor->id,
                'action' => 'unlock',
                'pairing_revision' => $pairing->pairing_revision,
                'status' => 'waiting',
                'reason' => $reason,
                'issued_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            if ($command->expires_at->lte(CarbonImmutable::now('UTC'))) {
                $command->update(['status' => 'invalidated', 'broker_outcome' => 'failed', 'ack_status' => 'timeout']);
                $this->audit($freshActor, $room, $device->id, 'expired', 'Perintah kedaluwarsa sebelum dikirim.');
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Perintah kedaluwarsa sebelum dikirim. Silakan coba lagi.',
                ]);
            }

            $topic = 'rooms/v1/devices/'.$device->device_id.'/command';
            $payload = [
                'command_id' => $command->command_id,
                'action' => 'unlock',
                'pairing_revision' => $pairing->pairing_revision,
                'issued_at' => $command->issued_at->toIso8601ZuluString(),
                'expires_at' => $command->expires_at->toIso8601ZuluString(),
            ];

            try {
                $this->transport->publish($topic, $payload);
                $command->update([
                    'status' => 'published',
                    'broker_outcome' => 'published',
                    'published_at' => CarbonImmutable::now('UTC'),
                ]);
                $this->audit($freshActor, $room, $device->id, 'published', 'Terkirim ke broker: '.$reason);
            } catch (Throwable) {
                $command->update([
                    'status' => 'failed',
                    'broker_outcome' => 'failed',
                    'ack_reason' => 'Gagal mengirim perintah ke broker MQTT.',
                ]);
                $this->audit($freshActor, $room, $device->id, 'failed', 'Gagal kirim ke broker: '.$reason);
                throw ValidationException::withMessages([
                    'buka_kunci' => 'Gagal mengirim perintah ke broker MQTT. Silakan periksa koneksi.',
                ]);
            }

            return $command->fresh();
        } finally {
            $lock->release();
        }
    }

    private function audit(User $actor, Room $room, ?int $deviceId, string $decision, string $reason): void
    {
        AccessLog::create([
            'room_id' => $room->id,
            'device_id' => $deviceId,
            'actor_id' => $actor->id,
            'event_type' => 'manual_unlock',
            'decision' => $decision,
            'reason' => $reason,
            'occurred_at' => CarbonImmutable::now('UTC'),
        ]);

        $this->logger->record(
            $actor,
            'door.manual_unlock',
            $room->name.' ('.$room->code.')',
            $room,
            in_array($decision, ['published', 'executed', 'accepted'], true) ? 'Berhasil' : 'Gagal',
            $reason,
        );
    }
}
