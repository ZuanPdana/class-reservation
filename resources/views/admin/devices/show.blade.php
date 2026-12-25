@extends('layouts.admin')

@section('title', $device->name)

@section('content')
@use('App\Services\LocalTime')
@php
    $pairing = $device->activePairing;
@endphp
<a href="{{ route('admin.devices.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke daftar perangkat</a>
<div class="mt-2 flex flex-wrap items-center gap-3">
    <h1 class="page-title">{{ $device->name }}</h1>
    <span class="font-mono text-sm text-ink-muted">{{ $device->device_id }}</span>
</div>

<div class="mt-4 grid gap-6 lg:grid-cols-2">
    <section class="card p-5" aria-labelledby="status-title">
        <h2 id="status-title" class="section-title">Status perangkat</h2>
        <dl class="mt-3 grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
            <dt class="text-ink-muted">Pasangan</dt><dd>{{ $pairing ? $pairing->room->name : 'Belum Dipasangkan' }}</dd>
            <dt class="text-ink-muted">Heartbeat terakhir</dt><dd class="tabular-nums">{{ $device->last_heartbeat_at ? LocalTime::dateTime($device->last_heartbeat_at) : 'Belum pernah' }}</dd>
            <dt class="text-ink-muted">Provisioning</dt><dd>{{ $device->provisioningLabel() }}</dd>
            <dt class="text-ink-muted">Firmware</dt><dd>{{ $device->firmware_version ?: 'Tidak diketahui' }}</dd>
        </dl>
    </section>

    <section class="card p-5" aria-labelledby="sensor-title">
        <h2 id="sensor-title" class="section-title">Sensor pintu dan perintah</h2>
        <div x-data="liveHtmlRegion(@js(route('admin.devices.door-status', $device)))" class="mt-3">
            <div x-ref="region"><x-door-status :device="$device" /></div>
            <p x-show="failed" x-cloak class="mt-2 text-xs font-medium text-red-700" role="status">Status perangkat gagal diperbarui.</p>
        </div>
        @if ($pairing)
            <div class="mt-4 border-t border-line pt-4"><x-manual-door-control :room="$pairing->room" /></div>
        @else
            <p class="mt-3 text-xs text-ink-muted">Kontrol kunci tidak tersedia karena perangkat belum dipasangkan.</p>
            <div class="mt-2 flex flex-wrap gap-2"><button type="button" class="btn btn-primary btn-sm" disabled><x-icon name="unlock" class="size-4" /> Buka Kunci</button><button type="button" class="btn btn-danger-solid btn-sm" disabled><x-icon name="lock" class="size-4" /> Kunci Pintu</button></div>
        @endif
        <dl class="mt-3 grid grid-cols-[10rem_1fr] gap-y-2 border-t border-line pt-3 text-sm">
            <dt class="text-ink-muted">Perintah terakhir</dt><dd>{{ $command ? $command->action.' · '.LocalTime::dateTime($command->issued_at) : 'Belum ada' }}</dd>
            <dt class="text-ink-muted">Pengakuan broker</dt><dd>{{ $command?->published_at ? LocalTime::dateTime($command->published_at) : 'Belum ada' }}</dd>
            <dt class="text-ink-muted">Hasil perintah</dt><dd>{{ $command ? ($command->acknowledged_at ? ucfirst($command->status).' · '.LocalTime::dateTime($command->acknowledged_at) : ucfirst($command->status)) : 'Belum ada' }}</dd>
        </dl>
        <p class="mt-3 flex items-start gap-2 text-xs text-ink-muted"><x-icon name="info" class="size-4" /> Pengakuan broker, hasil perintah, dan posisi pintu adalah fakta terpisah. Sensor Hall tidak memastikan posisi kunci. Kontrol manual hanya tersedia untuk Admin dan Pengelola yang berwenang.</p>
    </section>

    <section class="card p-5" aria-labelledby="pairing-title">
        <h2 id="pairing-title" class="section-title">Pasangan ruangan</h2>
        @if ($device->is_active)
            @if ($target && ($impact['previousRoom'] || $impact['replacedDevice']))
                <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="alert">
                    <p class="font-semibold">Dampak pemindahan ke {{ $target->name }}:</p>
                    <ul class="mt-1 list-disc pl-5">
                        @if ($impact['previousRoom'])
                            <li>{{ $impact['previousRoom']->name }} tidak lagi memiliki perangkat.</li>
                        @endif
                        @if ($impact['replacedDevice'])
                            <li>{{ $impact['replacedDevice']->name }} dilepas dari {{ $target->name }}.</li>
                        @endif
                        <li>{{ $impact['pendingCommands'] }} perintah tertunda akan dibatalkan. Tidak ada perintah buka kunci yang dikirim.</li>
                    </ul>
                    <form method="POST" action="{{ route('admin.devices.pair', $device) }}" class="mt-3 flex gap-2">
                        @csrf
                        <input type="hidden" name="room_id" value="{{ $target->id }}">
                        <input type="hidden" name="konfirmasi" value="1">
                        <button type="submit" class="btn btn-primary btn-sm">Konfirmasi Pemindahan</button>
                        <a href="{{ route('admin.devices.show', $device) }}" class="btn btn-secondary btn-sm">Batal</a>
                    </form>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.devices.pair', $device) }}" class="mt-3 flex flex-wrap items-end gap-2">
                @csrf
                <div class="min-w-48 flex-1">
                    <label class="label" for="room_id">{{ $pairing ? 'Pindahkan ke ruangan' : 'Pasangkan ke ruangan' }}</label>
                    <select id="room_id" name="room_id" class="input" required>
                        <option value="">Pilih ruangan</option>
                        @foreach ($rooms as $room)
                            <option value="{{ $room->id }}" @selected($target?->id === $room->id) @disabled($pairing?->room_id === $room->id)>
                                {{ $room->name }}{{ $room->activePairing ? ' · berisi '.$room->activePairing->device->name : ' · kosong' }}
                            </option>
                        @endforeach
                    </select>
                    @error('room_id')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn btn-secondary">Pasangkan</button>
            </form>
            @if ($pairing)
                <form method="POST" action="{{ route('admin.devices.unpair', $device) }}" class="mt-3" data-confirm="Lepas {{ $device->name }} dari {{ $pairing->room->name }}? Perintah tertunda akan dibatalkan.">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm">Lepas Pasangan</button>
                </form>
            @endif
        @else
            <p class="mt-3 text-sm text-ink-muted">Aktifkan perangkat untuk memasangkannya.</p>
        @endif
    </section>

    <section class="card p-5" aria-labelledby="security-title">
        <h2 id="security-title" class="section-title">Kredensial dan aktivasi</h2>
        <p class="mt-2 text-sm text-ink-muted">Kredensial perangkat terpisah dari kredensial backend. Setelah dirotasi, perbarui juga kredensial di konsol EMQX dan pada perangkat.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            @if ($device->is_active)
                <form method="POST" action="{{ route('admin.devices.credential', $device) }}" data-reload-after="1500"
                    data-confirm="Buat kredensial baru untuk {{ $device->name }}? Kredensial lama tidak berlaku lagi dan berkas baru diunduh satu kali.">
                    @csrf
                    <button type="submit" class="btn btn-secondary"><x-icon name="key" class="size-4" /> Rotasi Kredensial</button>
                </form>
                <form method="POST" action="{{ route('admin.devices.deactivate', $device) }}" data-confirm="Nonaktifkan {{ $device->name }}? Pasangan dilepas dan perintah tertunda dibatalkan.">
                    @csrf
                    <button type="submit" class="btn btn-danger">Nonaktifkan</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.devices.activate', $device) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Aktifkan Kembali</button>
                </form>
            @endif
        </div>
    </section>
</div>

<section class="card mt-6" aria-labelledby="history-title">
    <h2 id="history-title" class="section-title border-b border-line p-4">Riwayat pasangan</h2>
    @if ($device->pairings->isEmpty())
        <p class="p-4 text-sm text-ink-muted">Belum pernah dipasangkan.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th scope="col">Ruangan</th><th scope="col">Revisi</th><th scope="col">Dipasangkan</th><th scope="col">Dilepas</th></tr></thead>
                <tbody>
                    @foreach ($device->pairings as $history)
                        <tr>
                            <td>{{ $history->room->name }}</td>
                            <td class="tabular-nums">{{ $history->pairing_revision }}</td>
                            <td class="tabular-nums">{{ LocalTime::dateTime($history->paired_at) }}</td>
                            <td class="tabular-nums">{{ $history->unpaired_at ? LocalTime::dateTime($history->unpaired_at) : 'Aktif' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
