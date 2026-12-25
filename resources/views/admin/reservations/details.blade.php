@use('App\Services\LocalTime')
@php
    $device = $reservation->room->activePairing?->device;
@endphp
<dl class="grid gap-3 text-sm sm:grid-cols-[9rem_1fr] sm:gap-x-4">
    <dt class="text-ink-muted">Ruangan</dt>
    <dd class="font-semibold">{{ $reservation->room->name }} <span class="font-normal text-ink-muted">({{ $reservation->room->code }} · {{ $reservation->room->category->name }})</span></dd>
    <dt class="text-ink-muted">Pemilik reservasi</dt>
    <dd>{{ $reservation->owner->name }} <span class="text-ink-muted">· {{ $reservation->owner->email }}</span></dd>
    <dt class="text-ink-muted">Dibuat oleh</dt>
    <dd>{{ $reservation->initiator?->name ?? 'Penyewa sendiri' }} <span class="text-ink-muted">· {{ LocalTime::dateTime($reservation->created_at) }}</span></dd>
    <dt class="text-ink-muted">Jadwal</dt>
    <dd class="tabular-nums">{{ LocalTime::date($reservation->starts_at) }}<br>{{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</dd>
    @if ($reservation->status === 'cancelled')
        <dt class="text-ink-muted">Pembatalan</dt>
        <dd>{{ $reservation->cancellation_reason ?: 'Tanpa alasan' }}{{ $reservation->cancelled_at ? ' · '.LocalTime::dateTime($reservation->cancelled_at) : '' }}</dd>
    @endif
    <dt class="text-ink-muted">Perangkat ruangan</dt>
    <dd>
        @if ($device)
            <a href="{{ route('admin.devices.show', $device) }}" class="font-semibold text-brand hover:underline">{{ $device->name }}</a>
            <span @class(['badge ml-1', 'badge-brand' => $device->isConnected(), 'badge-danger' => ! $device->isConnected() && $device->is_active, 'badge-neutral' => ! $device->is_active])>
                <x-icon :name="$device->isConnected() ? 'wifi' : 'wifi-off'" class="size-3.5" />{{ $device->connectivityLabel() }}
            </span>
            <br><span class="text-ink-muted">Heartbeat terakhir: {{ $device->last_heartbeat_at ? LocalTime::dateTime($device->last_heartbeat_at) : 'belum pernah' }}</span>
        @else
            <span class="text-ink-muted">Belum ada perangkat terpasang.</span>
        @endif
    </dd>
</dl>
<p class="mt-4 flex items-start gap-2 text-xs text-ink-muted">
    <x-icon name="info" class="size-4" /> Kode akses Penyewa bersifat pribadi dan tidak ditampilkan kepada Admin.
</p>
