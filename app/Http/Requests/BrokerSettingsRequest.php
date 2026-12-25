<?php

namespace App\Http\Requests;

use App\Models\EmqxConfig;
use App\Services\BrokerSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared rules for testing and saving broker settings. */
class BrokerSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:253', 'regex:/^[A-Za-z0-9.-]+$/', $this->permittedHost(...)],
            'port' => ['required', 'integer', Rule::in(config('emqx.allowed_ports'))],
            'scheme' => ['required', Rule::in(['tls', 'tcp']), $this->permittedScheme(...)],
            'backend_username' => ['nullable', 'string', 'max:255'],
            'backend_password' => ['nullable', 'string', 'max:255'],
            'ca_certificate' => ['nullable', 'string', 'max:20000', $this->validCertificate(...)],
            'management_url' => ['nullable', 'string', 'max:255', 'url:https'],
            'management_token' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'host.required' => 'Host EMQX wajib diisi.',
            'host.regex' => 'Host tidak boleh mengandung URL, jalur atau karakter pemisah.',
            'port.in' => 'Port MQTT yang diizinkan: '.implode(', ', config('emqx.allowed_ports')).'.',
            'management_url.url' => 'URL Management API harus diawali https://.',
        ];
    }

    /**
     * Candidate settings, keeping existing secrets when the replacement field is empty.
     */
    public function candidate(): BrokerSettings
    {
        $saved = EmqxConfig::query()->latest('id')->first();
        $sameAsEnvironment = $this->input('host') === config('emqx.host');
        $password = $this->filled('backend_password')
            ? $this->input('backend_password')
            : ($saved ? $saved->backend_password_encrypted : ($sameAsEnvironment ? config('emqx.password') : null));
        $certificate = $this->filled('ca_certificate') ? $this->input('ca_certificate') : $saved?->ca_certificate;

        return new BrokerSettings(
            host: $this->input('host'),
            port: $this->integer('port'),
            scheme: $this->input('scheme'),
            username: $this->input('backend_username') ?: null,
            password: $password,
            caCertificate: $certificate,
            caFile: $certificate ? null : config('emqx.ca_file'),
            source: 'candidate',
        );
    }

    /** True when the form holds exactly the saved connection, with no new secret. */
    public function matchesSaved(EmqxConfig $saved): bool
    {
        return $this->input('host') === $saved->host
            && $this->integer('port') === (int) $saved->port
            && $this->input('scheme') === $saved->scheme
            && ($this->input('backend_username') ?: null) === $saved->backend_username
            && ! $this->filled('backend_password')
            && (! $this->filled('ca_certificate') || trim($this->input('ca_certificate')) === trim((string) $saved->ca_certificate));
    }

    private function permittedHost(string $attribute, mixed $value, Closure $fail): void
    {
        $host = strtolower((string) $value);

        // Link-local, unspecified and cloud metadata addresses are never brokers.
        if ($host === '0.0.0.0' || str_starts_with($host, '169.254.') || $host === 'metadata.google.internal') {
            $fail('Host ini tidak diizinkan.');

            return;
        }

        $allowed = array_map('strtolower', config('emqx.allowed_hosts'));
        $permitted = $allowed === [] || collect($allowed)->contains(
            fn (string $entry): bool => str_starts_with($entry, '.') ? str_ends_with($host, $entry) : $host === $entry,
        );

        if (! $permitted) {
            $fail('Host tidak termasuk daftar broker yang diizinkan.');
        }
    }

    private function permittedScheme(string $attribute, mixed $value, Closure $fail): void
    {
        $host = strtolower((string) $this->input('host'));
        $local = $host === 'localhost' || preg_match('/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $host) === 1;

        if ($value === 'tcp' && ! $local && ! app()->environment('local', 'testing')) {
            $fail('Koneksi TCP tanpa TLS hanya diizinkan untuk broker lokal.');
        }
    }

    private function validCertificate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! str_contains((string) $value, '-----BEGIN CERTIFICATE-----') || openssl_x509_read((string) $value) === false) {
            $fail('Sertifikat CA harus berupa sertifikat PEM yang valid.');
        }
    }
}
