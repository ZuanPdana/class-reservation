@use('App\Services\LocalTime')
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
        <td class="whitespace-nowrap tabular-nums">{{ $device->last_heartbeat_at ? LocalTime::dateTime($device->last_heartbeat_at) : 'Belum pernah' }}</td>
        <td><x-door-status :device="$device" :show-connectivity="false" /></td>
        <td>
            <div class="flex justify-end gap-2">
                <a href="{{ route('admin.devices.show', $device) }}" class="btn btn-secondary btn-sm">Kelola<span class="sr-only"> {{ $device->name }}</span></a>
                @include('admin.devices.delete')
            </div>
        </td>
    </tr>
@endforeach
