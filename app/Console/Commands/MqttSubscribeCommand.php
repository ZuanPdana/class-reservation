<?php

namespace App\Console\Commands;

use App\Contracts\MqttTransport;
use App\Models\Device;
use App\Services\AccessService;
use App\Services\BrokerHealth;
use App\Services\DeviceTelemetry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

#[Signature('mqtt:subscribe')]
#[Description('Menjalankan subscriber MQTT Laravel untuk perangkat reservasi')]
class MqttSubscribeCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(MqttTransport $transport, BrokerHealth $health, DeviceTelemetry $telemetry): int
    {
        $version = $health->configVersion();
        $lastRecorded = 0;
        $connected = false;

        $this->info('Subscriber MQTT aktif. Tekan Ctrl+C untuk menghentikan.');

        while (! $this->laravel->isDownForMaintenance()) {
            try {
                if ($health->configVersion() !== $version) {
                    $version = $health->configVersion();
                    $transport->disconnect();
                    $connected = false;
                    $this->info('Konfigurasi broker diperbarui, menyambung ulang.');
                }

                if (! $connected) {
                    $this->subscribe($transport, $telemetry);
                    $connected = true;
                }

                $transport->loop(1);

                if (time() - $lastRecorded >= 10) {
                    $health->recordSubscriberHeartbeat();
                    $lastRecorded = time();
                }
            } catch (Throwable $exception) {
                // Exception messages can echo connection details, so only the type is logged.
                Log::warning('Subscriber MQTT terputus, mencoba lagi.', ['error' => $exception::class]);
                $this->warn('Koneksi broker terputus, mencoba lagi dalam 5 detik.');
                rescue(fn () => $transport->disconnect(), report: false);
                $connected = false;
                Sleep::for(5)->seconds();
            }
        }
        $transport->disconnect();

        return self::SUCCESS;
    }

    private function subscribe(MqttTransport $transport, DeviceTelemetry $telemetry): void
    {
        $accessService = app(AccessService::class);

        $transport->subscribe('rooms/v1/devices/+/access/request', function (string $topic, array $payload) use ($transport, $accessService): void {
            if (! preg_match('#^rooms/v1/devices/([^/]+)/access/request$#', $topic, $matches)) {
                return;
            }

            $device = Device::where('device_id', $matches[1])->where('is_active', true)->first();
            if (! $device) {
                Log::warning('Permintaan akses MQTT ditolak karena perangkat tidak dikenal.');

                return;
            }

            if (! isset($payload['request_id'], $payload['type'])
                || ! in_array($payload['type'], ['enter', 'code', '*', 'star'], true)) {
                Log::warning('Permintaan akses MQTT ditolak karena kontrak tidak valid.', [
                    'device_id' => $device->device_id,
                ]);

                return;
            }

            $result = $accessService->evaluateKeypadRequest($device, $payload);
            $transport->publish('rooms/v1/devices/'.$device->device_id.'/access/result', $result);
        });

        $transport->subscribe('rooms/v1/devices/+/presence', function (string $topic, array $payload) use ($telemetry): void {
            $telemetry->presence(explode('/', $topic)[3] ?? '', $payload);
        });

        $transport->subscribe('rooms/v1/devices/+/event', function (string $topic, array $payload) use ($telemetry): void {
            $telemetry->sensor(explode('/', $topic)[3] ?? '', $payload);
        });

        $transport->subscribe('rooms/v1/devices/+/ack', function (string $topic, array $payload) use ($telemetry): void {
            $telemetry->ack(explode('/', $topic)[3] ?? '', $payload);
        });
    }
}
