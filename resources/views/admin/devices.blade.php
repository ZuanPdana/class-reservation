@extends('layouts.admin')

@section('title', 'Perangkat IoT')

@section('content')
@use('App\Services\LocalTime')
<div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="page-title">Perangkat IoT</h1>
    <a href="#daftarkan" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Daftarkan Perangkat</a>
</div>

<nav class="mt-4 flex flex-wrap gap-2" aria-label="Filter konektivitas">
    @foreach ([null => 'Semua', ...$statusFilters] as $key => $label)
        @php $active = ($status ?? '') === (string) $key; @endphp
        <a href="{{ route('admin.devices.index', array_filter(['status' => $key, 'q' => $search])) }}" @class(['btn btn-sm border', 'border-brand bg-brand-soft text-brand-strong' => $active, 'border-line bg-white' => ! $active]) @if ($active) aria-current="page" @endif>
            {{ $label }} <span class="tabular-nums text-ink-muted">({{ $counts[$key] }})</span>
        </a>
    @endforeach
</nav>

<form method="GET" class="card mt-3 flex flex-wrap items-end gap-3 p-4" role="search">
    @if ($status)
        <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <div class="min-w-52 flex-1">
        <label class="label" for="q">Cari nama atau ID perangkat</label>
        <input id="q" type="search" name="q" value="{{ $search }}" class="input">
    </div>
    <button type="submit" class="btn btn-secondary"><x-icon name="search" class="size-4" /> Cari</button>
</form>

<div class="card mt-4">
    @if ($devices->isEmpty())
        <p class="p-6 text-sm text-ink-muted">{{ $counts[null] === 0 ? 'Belum ada perangkat terdaftar.' : 'Tidak ada perangkat yang cocok.' }}</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar perangkat</caption>
                <thead>
                    <tr>
                        <th scope="col">Perangkat</th>
                        <th scope="col">Ruangan</th>
                        <th scope="col">Provisioning</th>
                        <th scope="col">Konektivitas</th>
                        <th scope="col">Heartbeat terakhir</th>
                        <th scope="col">Sensor pintu</th>
                        <th scope="col"><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($devices as $device)
                        <tr>
                            <td><p class="font-semibold">{{ $device->name }}</p><p class="font-mono text-xs text-ink-muted">{{ $device->device_id }}</p></td>
                            <td>
                                @if ($device->activePairing)
                                    {{ $device->activePairing->room->name }}
                                @else
                                    <span class="badge badge-neutral">Belum Dipasangkan</span>
                                @endif
                            </td>
                            <td class="text-ink-muted">{{ $device->provisioningLabel() }}</td>
                            <td>
                                <span @class(['badge', 'badge-brand' => $device->isConnected(), 'badge-neutral' => ! $device->is_active, 'badge-danger' => $device->is_active && ! $device->isConnected()])>
                                    <x-icon :name="$device->isConnected() ? 'wifi' : 'wifi-off'" class="size-3.5" />{{ $device->connectivityLabel() }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap tabular-nums">{{ $device->last_heartbeat_at ? LocalTime::age($device->last_heartbeat_at) : 'Belum pernah' }}</td>
                            <td>{{ $device->hasFreshSensorReading() ? 'Terbaru' : ($device->last_sensor_at ? 'Usang' : 'Belum ada data') }}</td>
                            <td class="text-right"><a href="{{ route('admin.devices.show', $device) }}" class="btn btn-secondary btn-sm">Kelola<span class="sr-only"> {{ $device->name }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$devices" class="mt-4" />

<section id="daftarkan" class="card mt-6 max-w-2xl scroll-mt-20 p-5" aria-labelledby="register-title">
    <h2 id="register-title" class="section-title">Daftarkan Perangkat</h2>
    <p class="text-sm text-ink-muted">Perangkat dapat didaftarkan sebelum ruangannya tersedia.</p>
    <form method="POST" action="{{ route('admin.devices.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">
        @csrf
        <div>
            <label class="label" for="name">Nama perangkat</label>
            <input id="name" name="name" value="{{ old('name') }}" required maxlength="100" class="input">
            @error('name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="device_id">ID perangkat</label>
            <input id="device_id" name="device_id" value="{{ old('device_id') }}" required pattern="[A-Za-z0-9_\-]{1,64}" class="input font-mono" aria-describedby="device-id-help">
            <p id="device-id-help" class="mt-1 text-xs text-ink-muted">Huruf, angka, garis bawah atau tanda hubung.</p>
            @error('device_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn btn-primary w-fit">Daftarkan Perangkat</button>
    </form>
</section>
@endsection
