<?php

namespace App\Services;

use App\Models\Device;
use App\Models\EmqxConfig;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BrokerHealth
{
    private const SUBSCRIBER_KEY = 'mqtt:subscriber:last-seen';

    private const CONFIG_VERSION_KEY = 'mqtt:config-version';

    private const SUBSCRIBER_TIMEOUT_SECONDS = 30;

    public function recordSubscriberHeartbeat(): void
    {
        Cache::forever(self::SUBSCRIBER_KEY, now()->getTimestamp());
    }

    public function subscriberLastSeen(): ?CarbonImmutable
    {
        $timestamp = Cache::get(self::SUBSCRIBER_KEY);

        return $timestamp ? CarbonImmutable::createFromTimestamp($timestamp, 'UTC') : null;
    }

    public function subscriberIsHealthy(): bool
    {
        return (bool) $this->subscriberLastSeen()?->gte(now()->subSeconds(self::SUBSCRIBER_TIMEOUT_SECONDS));
    }

    public function subscriberLabel(): string
    {
        return match (true) {
            $this->subscriberIsHealthy() => 'Aktif',
            $this->subscriberLastSeen() !== null => 'Tidak Aktif',
            default => 'Belum Pernah Berjalan',
        };
    }

    /** Tells the running subscriber to reconnect with the saved settings. */
    public function requestReload(): void
    {
        Cache::forever(self::CONFIG_VERSION_KEY, (string) Str::uuid());
    }

    public function configVersion(): ?string
    {
        return Cache::get(self::CONFIG_VERSION_KEY);
    }

    /**
     * The single broker-level problem, if any, so it is reported once rather than
     * as a list of offline devices.
     *
     * @return array{code: string, title: string, message: string}|null
     */
    public function problem(): ?array
    {
        if (! BrokerSettings::current()->isConfigured()) {
            return [
                'code' => 'unconfigured',
                'title' => 'Broker EMQX belum dikonfigurasi',
                'message' => 'Status perangkat tidak dapat diperbarui sampai broker diatur.',
            ];
        }

        if (EmqxConfig::query()->latest('id')->value('status') === 'Gagal') {
            return [
                'code' => 'failed',
                'title' => 'Koneksi broker gagal',
                'message' => 'Periksa pengaturan EMQX lalu jalankan uji koneksi.',
            ];
        }

        if (! $this->subscriberIsHealthy()) {
            return [
                'code' => 'subscriber',
                'title' => 'Subscriber MQTT tidak aktif',
                'message' => 'Jalankan "php artisan mqtt:subscribe" agar status perangkat diperbarui.',
            ];
        }

        return null;
    }

    /** Device readings are only trustworthy while telemetry is still arriving. */
    public function deviceDataAvailable(): bool
    {
        return $this->subscriberIsHealthy()
            || Device::query()->where('last_heartbeat_at', '>=', Device::freshHeartbeatThreshold())->exists();
    }
}
