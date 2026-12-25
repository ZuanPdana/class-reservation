<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\MqttTransport;
use App\Http\Controllers\Controller;
use App\Http\Requests\BrokerSettingsRequest;
use App\Models\ActivityLog;
use App\Models\EmqxConfig;
use App\Services\ActivityLogger;
use App\Services\AdminNotifier;
use App\Services\BrokerHealth;
use App\Services\BrokerSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;
use Throwable;

class BrokerController extends Controller
{
    private const SECRET_FIELDS = ['backend_password', 'management_token', 'ca_certificate', '_token'];

    public function show(BrokerHealth $health): View
    {
        return view('admin.broker', [
            'config' => EmqxConfig::query()->latest('id')->first(),
            'settings' => BrokerSettings::current(),
            'lastTest' => ActivityLog::query()->whereIn('action', ['broker.tested', 'broker.saved'])->latest()->latest('id')->first(),
            'subscriberLabel' => $health->subscriberLabel(),
            'subscriberSeen' => $health->subscriberLastSeen(),
            'simulated' => config('emqx.transport') === 'fake',
        ]);
    }

    /** Tests the form values without publishing or changing the saved settings. */
    public function test(BrokerSettingsRequest $request, MqttTransport $transport, ActivityLogger $logger, AdminNotifier $notifier): RedirectResponse
    {
        $candidate = $request->candidate();
        $error = $this->tryConnect($transport, $candidate);

        $logger->record(
            $request->user(),
            'broker.tested',
            $candidate->label(),
            outcome: $error ? 'Gagal' : 'Berhasil',
            description: $error ?? $this->simulationNote(),
        );

        $saved = EmqxConfig::query()->latest('id')->first();
        if ($saved && $request->matchesSaved($saved)) {
            $saved->update(['status' => $error ? 'Gagal' : 'Siap', 'last_tested_at' => now('UTC'), 'last_error' => $error]);

            if ($error) {
                $notifier->notify('broker-failed', 'Koneksi broker gagal', $error, route('admin.emqx.show', absolute: false));
            }
        }

        return back()
            ->withInput($request->except(self::SECRET_FIELDS))
            ->with($error ? 'peringatan' : 'sukses', $error ?? 'Uji koneksi berhasil. Pengaturan belum disimpan.'.($this->simulationNote() ? ' '.$this->simulationNote() : ''));
    }

    /** Saves only settings that connect, so a failed replacement never breaks a working one. */
    public function save(BrokerSettingsRequest $request, MqttTransport $transport, ActivityLogger $logger, BrokerHealth $health): RedirectResponse
    {
        $candidate = $request->candidate();
        $error = $this->tryConnect($transport, $candidate);

        if ($error) {
            $logger->record($request->user(), 'broker.saved', $candidate->label(), outcome: 'Gagal', description: $error);

            return back()
                ->withInput($request->except(self::SECRET_FIELDS))
                ->with('peringatan', 'Konfigurasi tidak disimpan. '.$error.' Pengaturan yang berlaku tidak berubah.');
        }

        $config = EmqxConfig::query()->latest('id')->first() ?? new EmqxConfig;
        $config->fill([
            'host' => $candidate->host,
            'port' => $candidate->port,
            'scheme' => $candidate->scheme,
            'backend_username' => $candidate->username,
            'management_url' => $request->input('management_url') ?: null,
            'status' => 'Siap',
            'last_error' => null,
            'last_tested_at' => now('UTC'),
        ]);
        $config->backend_password_encrypted = $candidate->password;
        if ($request->filled('ca_certificate')) {
            $config->ca_certificate = $request->input('ca_certificate');
        }
        if ($request->filled('management_token')) {
            $config->management_token_encrypted = $request->input('management_token');
        }

        $changed = collect(array_keys($config->getDirty()))->intersect([
            'host', 'port', 'scheme', 'backend_username', 'backend_password_encrypted', 'ca_certificate', 'management_url', 'management_token_encrypted',
        ]);
        $config->save();
        $health->requestReload();

        $logger->record(
            $request->user(),
            'broker.saved',
            $candidate->label(),
            $config,
            description: trim(($changed->isNotEmpty() ? 'Kolom berubah: '.$changed->map(fn (string $field): string => __('validation.attributes.'.str_replace('_encrypted', '', $field)))->join(', ').'. ' : '').$this->simulationNote()),
        );

        return redirect()->route('admin.emqx.show')
            ->with('sukses', 'Konfigurasi disimpan. Subscriber akan menyambung ulang dengan pengaturan baru.'.($this->simulationNote() ? ' '.$this->simulationNote() : ''));
    }

    /** Returns null on success, otherwise one actionable message without connection details. */
    private function tryConnect(MqttTransport $transport, BrokerSettings $settings): ?string
    {
        try {
            return $transport->testConnection($settings) ? null : 'Broker tidak dapat dijangkau. Periksa host, port dan skema, lalu coba lagi.';
        } catch (Throwable $exception) {
            Log::warning('Uji koneksi EMQX gagal.', ['error' => $exception::class, 'code' => $exception->getCode()]);
            $code = $exception instanceof ConnectingToBrokerFailedException ? $exception->getCode() : null;

            return match (true) {
                in_array($code, [ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_INVALID_CREDENTIALS, ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_UNAUTHORIZED], true) => 'Broker menolak nama pengguna atau kata sandi. Periksa kredensial backend, lalu coba lagi.',
                $code === ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_TLS_ERROR => 'Verifikasi TLS gagal. Periksa nama host dan sertifikat CA, lalu coba lagi.',
                default => 'Broker tidak dapat dijangkau. Periksa host, port dan skema, lalu coba lagi.',
            };
        }
    }

    private function simulationNote(): string
    {
        return config('emqx.transport') === 'fake' ? '(Simulasi, tanpa broker asli.)' : '';
    }
}
