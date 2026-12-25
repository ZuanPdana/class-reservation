<?php

namespace App\Services;

use App\Contracts\MqttTransport;
use Illuminate\Support\Sleep;

class FakeMqttTransport implements MqttTransport
{
    public array $published = [];

    /** @var array<int, BrokerSettings|null> */
    public array $tested = [];

    public function testConnection(?BrokerSettings $settings = null): bool
    {
        $this->tested[] = $settings;

        return true;
    }

    public function publish(string $topic, array $payload): void
    {
        $this->published[] = ['topic' => $topic, 'payload' => $payload];
    }

    public function subscribe(string $topicFilter, callable $handler): void {}

    public function loop(int $seconds): void
    {
        // Wait like a real client would, so a simulated subscriber does not spin.
        Sleep::for($seconds)->seconds();
    }

    public function disconnect(): void {}
}
