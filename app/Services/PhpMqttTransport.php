<?php

namespace App\Services;

use App\Contracts\MqttTransport;
use Illuminate\Support\Facades\File;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

class PhpMqttTransport implements MqttTransport
{
    private ?MqttClient $client = null;

    public function testConnection(?BrokerSettings $settings = null): bool
    {
        $settings ??= BrokerSettings::current();
        $client = new MqttClient(
            (string) $settings->host,
            $settings->port,
            'laravel-test-'.bin2hex(random_bytes(4)),
        );
        $client->connect($this->connectionSettings($settings), true);
        $client->disconnect();

        return true;
    }

    public function publish(string $topic, array $payload): void
    {
        $client = $this->client();
        $client->publish($topic, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 1, false);
    }

    public function subscribe(string $topicFilter, callable $handler): void
    {
        $this->client()->subscribe(
            $topicFilter,
            function (string $topic, string $message) use ($handler): void {
                $payload = json_decode($message, true);
                $handler($topic, is_array($payload) ? $payload : []);
            },
            1,
        );
    }

    /** Processes messages for about the given time, then returns so the worker can check for reloads. */
    public function loop(int $seconds): void
    {
        $startedAt = microtime(true);

        do {
            $this->client()->loopOnce($startedAt, true);
        } while (microtime(true) - $startedAt < $seconds);
    }

    public function disconnect(): void
    {
        $client = $this->client;
        $this->client = null;
        $client?->disconnect();
    }

    private function client(): MqttClient
    {
        if ($this->client) {
            return $this->client;
        }

        $settings = BrokerSettings::current();
        $client = new MqttClient(
            (string) $settings->host,
            $settings->port,
            (string) config('emqx.client_id'),
        );
        $client->connect($this->connectionSettings($settings), true);

        return $this->client = $client;
    }

    private function connectionSettings(BrokerSettings $broker): ConnectionSettings
    {
        $settings = (new ConnectionSettings)
            ->setConnectTimeout(5)
            ->setSocketTimeout(5)
            ->setKeepAliveInterval(30)
            ->setUsername($broker->username)
            ->setPassword($broker->password);

        if ($broker->scheme === 'tls') {
            $settings = $settings
                ->setUseTls(true)
                ->setTlsVerifyPeer(true)
                ->setTlsVerifyPeerName(true)
                ->setTlsSelfSignedAllowed(false);

            $caFile = $broker->caCertificate ? $this->caFileFor($broker->caCertificate) : $broker->caFile;

            if ($caFile) {
                $settings = $settings->setTlsCertificateAuthorityFile($caFile);
            }
        }

        return $settings;
    }

    private function caFileFor(string $certificate): string
    {
        $path = storage_path('app/private/mqtt-ca/'.hash('sha256', $certificate).'.pem');

        if (! is_file($path)) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $certificate);
        }

        return $path;
    }
}
