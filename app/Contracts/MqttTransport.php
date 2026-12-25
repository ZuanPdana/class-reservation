<?php

namespace App\Contracts;

use App\Services\BrokerSettings;

interface MqttTransport
{
    /** Connects and disconnects without publishing. Uses the active settings when none are given. */
    public function testConnection(?BrokerSettings $settings = null): bool;

    public function publish(string $topic, array $payload): void;

    public function subscribe(string $topicFilter, callable $handler): void;

    public function loop(int $seconds): void;

    public function disconnect(): void;
}
