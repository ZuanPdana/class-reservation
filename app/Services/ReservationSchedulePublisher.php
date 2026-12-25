<?php

namespace App\Services;

use App\Contracts\MqttTransport;
use App\Models\Reservation;
use App\Models\RoomPairing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReservationSchedulePublisher
{
    public function __construct(private MqttTransport $transport) {}

    /**
     * @param  array<int, int>  $roomIds
     */
    public function afterCommit(array $roomIds): void
    {
        $roomIds = array_unique($roomIds);

        DB::afterCommit(function () use ($roomIds): void {
            foreach ($roomIds as $roomId) {
                $this->publishRoom($roomId);
            }
        });
    }

    public function publishOnline(): void
    {
        RoomPairing::query()
            ->whereNull('unpaired_at')
            ->whereHas('device', fn ($query) => $query->connected())
            ->orderBy('id')
            ->each(fn (RoomPairing $pairing) => $this->publishRoom($pairing->room_id, onlineOnly: true));
    }

    public function publishRoom(int $roomId, bool $onlineOnly = false): void
    {
        try {
            Cache::lock('reservation-schedule-'.$roomId, 15)->block(5, function () use ($roomId, $onlineOnly): void {
                $pairing = RoomPairing::query()
                    ->where('room_id', $roomId)
                    ->whereNull('unpaired_at')
                    ->with('device')
                    ->first();
                $device = $pairing?->device;

                if (! $device || ! $device->is_active || ($onlineOnly && ! $device->isConnected())) {
                    return;
                }

                $now = CarbonImmutable::now('UTC');
                $active = Reservation::query()->where('room_id', $roomId)->ongoing($now)->latest('ends_at')->first();
                $previous = Reservation::query()->where('room_id', $roomId)
                    ->countable()
                    ->where('ends_at', '>=', $now->subSeconds(10))
                    ->where('ends_at', '<=', $now)
                    ->latest('ends_at')
                    ->first();

                $this->transport->publish('rooms/v1/devices/'.$device->device_id.'/schedule', [
                    'pairing_revision' => $pairing->pairing_revision,
                    'end_ms' => $active?->ends_at->getTimestampMs() ?? 0,
                    'previous_ms' => $previous?->ends_at->getTimestampMs() ?? 0,
                    'issued_ms' => $now->getTimestampMs(),
                ]);
            });
        } catch (Throwable $exception) {
            Log::warning('Gagal mengirim jadwal MQTT; akan dicoba lagi saat penyegaran.', [
                'room_id' => $roomId,
                'error' => $exception::class,
            ]);
        }
    }
}
