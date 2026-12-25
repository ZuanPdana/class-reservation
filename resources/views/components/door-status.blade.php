@props(['device' => null, 'showConnectivity' => true])
@use('App\Services\LocalTime')
@php
    $doorLabel = $device?->doorStateLabel() ?? 'Status Tidak Diketahui';
@endphp
<div class="grid gap-1.5">
    <div class="flex flex-wrap items-center gap-1.5">
        @if ($showConnectivity && $device)
            <span @class(['badge', 'badge-brand' => $device->isConnected(), 'badge-danger' => ! $device->isConnected() && $device->is_active, 'badge-neutral' => ! $device->is_active])>
                <x-icon :name="$device->isConnected() ? 'wifi' : 'wifi-off'" class="size-3.5" />{{ $device->connectivityLabel() }}
            </span>
        @elseif ($showConnectivity)
            <span class="badge badge-neutral"><x-icon name="wifi-off" class="size-3.5" />Belum Ada Perangkat</span>
        @endif
        <span @class(['badge', 'badge-warning' => $doorLabel === 'Pintu Terbuka', 'badge-brand' => $doorLabel === 'Pintu Tertutup', 'badge-neutral' => $doorLabel === 'Status Tidak Diketahui'])>
            <x-icon name="door" class="size-3.5" />{{ $doorLabel }}
        </span>
    </div>
    <p class="text-xs text-ink-muted tabular-nums">
        Sensor Hall terakhir: {{ $device?->last_sensor_at ? LocalTime::dateTime($device->last_sensor_at) : 'Belum ada data' }}
    </p>
</div>
