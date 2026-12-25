@extends('layouts.admin')

@section('title', 'Pengaturan EMQX')

@section('content')
@use('App\Services\LocalTime')
@php
    // Tests recorded before the activity log existed only live on the saved row.
    $testedAt = $lastTest?->created_at ?? $config?->last_tested_at;
    $testedTarget = $lastTest?->target_label ?? ($config?->last_tested_at ? $settings->label() : null);
    $testState = match (true) {
        ! $settings->isConfigured() => 'Belum Dikonfigurasi',
        $lastTest !== null => $lastTest->outcome,
        $config?->last_tested_at !== null => $config->status === 'Gagal' ? 'Gagal' : 'Berhasil',
        default => 'Belum Diuji',
    };
    $hasPassword = $config !== null && $config->getRawOriginal('backend_password_encrypted') !== null;
    $hasToken = $config !== null && $config->getRawOriginal('management_token_encrypted') !== null;
    $hasCertificate = filled($config?->ca_certificate);
@endphp
<div class="flex flex-wrap items-center gap-3">
    <h1 class="page-title">Pengaturan EMQX</h1>
    @if ($simulated)
        <span class="badge badge-warning">Simulasi</span>
    @endif
</div>
@if ($simulated)
    <p class="mt-1 text-sm text-amber-800">Transport pengembangan aktif: hasil uji koneksi tidak membuktikan broker asli dapat dijangkau.</p>
@endif

<dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card p-4">
        <dt class="text-sm text-ink-muted">Broker terkonfigurasi</dt>
        <dd class="mt-1 break-all font-semibold">{{ $settings->label() }}</dd>
        <dd class="text-xs text-ink-muted">{{ $settings->source === 'saved' ? 'Disimpan dari halaman ini' : ($settings->isConfigured() ? 'Dari variabel lingkungan' : 'Isi formulir di bawah') }}</dd>
    </div>
    <div class="card p-4">
        <dt class="text-sm text-ink-muted">Uji koneksi terakhir</dt>
        <dd class="mt-1">
            <span @class(['badge', 'badge-brand' => $testState === 'Berhasil', 'badge-danger' => $testState === 'Gagal', 'badge-neutral' => ! in_array($testState, ['Berhasil', 'Gagal'], true)])>{{ $testState }}</span>
        </dd>
        @if ($testedAt)
            <dd class="mt-1 break-all text-xs text-ink-muted">{{ $testedTarget }}</dd>
            <dd class="text-xs text-ink-muted">Diperiksa {{ LocalTime::dateTime($testedAt) }}</dd>
        @endif
    </div>
    <div class="card p-4">
        <dt class="text-sm text-ink-muted">Status pengaturan tersimpan</dt>
        <dd class="mt-1 font-semibold">{{ $config?->status ?? 'Belum Dikonfigurasi' }}</dd>
        <dd class="text-xs text-ink-muted">{{ $config?->last_tested_at ? 'Diuji '.LocalTime::dateTime($config->last_tested_at) : 'Belum Diuji' }}</dd>
    </div>
    <div class="card p-4">
        <dt class="text-sm text-ink-muted">Subscriber MQTT</dt>
        <dd class="mt-1">
            <span @class(['badge', 'badge-brand' => $subscriberLabel === 'Aktif', 'badge-danger' => $subscriberLabel === 'Tidak Aktif', 'badge-neutral' => $subscriberLabel === 'Belum Pernah Berjalan'])>{{ $subscriberLabel }}</span>
        </dd>
        <dd class="mt-1 text-xs text-ink-muted">{{ $subscriberSeen ? 'Terakhir aktif '.LocalTime::age($subscriberSeen) : 'Jalankan php artisan mqtt:subscribe' }}</dd>
    </div>
</dl>

@if ($lastTest?->outcome === 'Gagal' && $lastTest->description)
    <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $lastTest->description }} Gunakan <span class="font-semibold">Uji Koneksi</span> untuk mencoba lagi.</p>
@endif

<form method="POST" action="{{ route('admin.emqx.save') }}" class="mt-6 grid max-w-3xl gap-6">
    @csrf
    <fieldset class="card grid gap-4 p-5 sm:grid-cols-2">
        <legend class="section-title float-left w-full sm:col-span-2">Koneksi MQTT backend</legend>
        <div class="sm:col-span-2">
            <label class="label" for="host">Host broker</label>
            <input id="host" name="host" value="{{ old('host', $config?->host ?? config('emqx.host')) }}" required class="input" placeholder="contoh.emqxsl.com" aria-describedby="host-help">
            <p id="host-help" class="mt-1 text-xs text-ink-muted">Nama host saja, tanpa http:// atau jalur.</p>
            @error('host')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="port">Port</label>
            <input id="port" name="port" type="number" value="{{ old('port', $config?->port ?? config('emqx.port')) }}" required class="input tabular-nums">
            @error('port')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="scheme">Skema</label>
            <select id="scheme" name="scheme" class="input">
                <option value="tls" @selected(old('scheme', $config?->scheme ?? config('emqx.scheme')) === 'tls')>TLS (disarankan, port 8883)</option>
                <option value="tcp" @selected(old('scheme', $config?->scheme ?? config('emqx.scheme')) === 'tcp')>TCP tanpa enkripsi (hanya lokal)</option>
            </select>
            @error('scheme')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="backend_username">Nama pengguna backend</label>
            <input id="backend_username" name="backend_username" value="{{ old('backend_username', $config?->backend_username) }}" class="input" autocomplete="off">
            @error('backend_username')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="backend_password">Kata sandi backend</label>
            <input id="backend_password" name="backend_password" type="password" autocomplete="new-password" class="input" placeholder="{{ $hasPassword ? '•••••••• tersimpan' : '' }}" aria-describedby="password-help">
            <p id="password-help" class="mt-1 text-xs text-ink-muted">Kosongkan untuk mempertahankan yang tersimpan. Isian tidak ditampilkan kembali.</p>
            @error('backend_password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="label" for="ca_certificate">Sertifikat CA (PEM, opsional)</label>
            <textarea id="ca_certificate" name="ca_certificate" rows="4" class="input font-mono text-xs" placeholder="{{ $hasCertificate ? 'Sertifikat tersimpan. Tempel sertifikat baru untuk mengganti.' : '-----BEGIN CERTIFICATE-----' }}"></textarea>
            <p class="mt-1 text-xs text-ink-muted">Verifikasi sertifikat dan nama host selalu aktif untuk TLS.</p>
            @error('ca_certificate')<p class="field-error">{{ $message }}</p>@enderror
        </div>
    </fieldset>

    <fieldset class="card grid gap-4 p-5 sm:grid-cols-2">
        <legend class="section-title float-left w-full sm:col-span-2">Management API (opsional)</legend>
        <div>
            <label class="label" for="management_url">URL Management API</label>
            <input id="management_url" name="management_url" type="url" value="{{ old('management_url', $config?->management_url) }}" class="input" placeholder="https://…">
            @error('management_url')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="management_token">Token Management API</label>
            <input id="management_token" name="management_token" type="password" autocomplete="new-password" class="input" placeholder="{{ $hasToken ? '•••••••• tersimpan' : '' }}">
            @error('management_token')<p class="field-error">{{ $message }}</p>@enderror
        </div>
    </fieldset>

    <p class="text-sm text-ink-muted">Kredensial tiap perangkat dikelola di halaman <a class="font-semibold text-brand underline" href="{{ route('admin.devices.index') }}">Perangkat IoT</a>. Pengujian hanya menyambung lalu memutus, tanpa mengirim perintah pintu.</p>

    <div class="flex flex-wrap gap-2">
        <button type="submit" class="btn btn-secondary" formaction="{{ route('admin.emqx.test') }}"><x-icon name="wifi" class="size-4" /> Uji Koneksi</button>
        <button type="submit" class="btn btn-primary">Simpan Konfigurasi</button>
    </div>
    <p class="-mt-4 text-xs text-ink-muted">Konfigurasi hanya disimpan jika koneksi berhasil.</p>
</form>
@endsection
