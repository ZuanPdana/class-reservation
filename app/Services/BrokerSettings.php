<?php

namespace App\Services;

use App\Models\EmqxConfig;

/**
 * Connection values for the backend MQTT client. A saved Admin configuration
 * replaces the environment connection values, so credentials are never mixed.
 */
final readonly class BrokerSettings
{
    public function __construct(
        public ?string $host,
        public int $port,
        public string $scheme,
        public ?string $username,
        #[\SensitiveParameter]
        public ?string $password,
        public ?string $caCertificate = null,
        public ?string $caFile = null,
        public string $source = 'env',
    ) {}

    public static function current(): self
    {
        $config = EmqxConfig::query()->latest('id')->first();

        if ($config) {
            return new self(
                host: $config->host,
                port: (int) $config->port,
                scheme: $config->scheme,
                username: $config->backend_username,
                password: $config->backend_password_encrypted,
                caCertificate: $config->ca_certificate,
                caFile: $config->ca_certificate ? null : config('emqx.ca_file'),
                source: 'saved',
            );
        }

        return new self(
            host: config('emqx.host'),
            port: (int) config('emqx.port'),
            scheme: (string) config('emqx.scheme'),
            username: config('emqx.username'),
            password: config('emqx.password'),
            caFile: config('emqx.ca_file'),
        );
    }

    public function isConfigured(): bool
    {
        return filled($this->host);
    }

    public function label(): string
    {
        return $this->isConfigured()
            ? $this->host.':'.$this->port.' ('.strtoupper($this->scheme).')'
            : 'Belum diatur';
    }
}
