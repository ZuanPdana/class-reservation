@extends('layouts.admin')

@section('title', 'Detail '.$reservation->reference)

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('manager.reservations.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline">
    <x-icon name="chevron-left" class="size-4" /> Kembali ke daftar reservasi
</a>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="page-title">{{ $reservation->reference }}</h1>
    <x-state-badge :state="$reservation->stateLabel()" />
</div>

<div class="card mt-4 max-w-3xl p-5">
    @php $device = $reservation->room->activePairing?->device; @endphp
    <dl class="grid gap-3 text-sm sm:grid-cols-[10rem_1fr] sm:gap-x-4">
        <dt class="text-ink-muted">Ruangan</dt>
        <dd class="font-semibold">{{ $reservation->room->name }} <span class="font-normal text-ink-muted">({{ $reservation->room->code }} · {{ $reservation->room->category?->name }})</span></dd>
        <dt class="text-ink-muted">Pemilik reservasi</dt>
        <dd>{{ $reservation->owner->name }} <span class="text-ink-muted">· {{ $reservation->owner->email }}</span></dd>
        <dt class="text-ink-muted">Dibuat oleh</dt>
        <dd>{{ $reservation->initiator?->name ?? 'Penyewa sendiri' }} <span class="text-ink-muted">· {{ LocalTime::dateTime($reservation->created_at) }}</span></dd>
        <dt class="text-ink-muted">Jadwal</dt>
        <dd class="tabular-nums">{{ LocalTime::date($reservation->starts_at) }}<br>{{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</dd>
        <dt class="text-ink-muted">Mode akses</dt>
        <dd>{{ $reservation->access_mode === 'code' ? 'Kode TOTP' : 'Enter' }}</dd>
        @if ($reservation->status === 'cancelled')
            <dt class="text-ink-muted">Pembatalan</dt>
            <dd>{{ $reservation->cancellation_reason ?: 'Tanpa alasan' }}{{ $reservation->cancelled_at ? ' · '.LocalTime::dateTime($reservation->cancelled_at) : '' }}</dd>
        @endif
        <dt class="text-ink-muted">Perangkat pintu</dt>
        <dd>
            @if ($device)
                <a href="{{ route('manager.doors.index', ['ruang' => $reservation->room->id]) }}" class="font-semibold text-brand hover:underline">{{ $device->name }}</a>
                <span @class(['badge ml-1', 'badge-brand' => $device->isConnected(), 'badge-danger' => ! $device->isConnected() && $device->is_active, 'badge-neutral' => ! $device->is_active])>{{ $device->connectivityLabel() }}</span>
            @else
                <span class="text-ink-muted">Belum ada perangkat terpasang.</span>
            @endif
        </dd>
    </dl>
    <p class="mt-4 flex items-start gap-2 text-xs text-ink-muted">
        <x-icon name="info" class="size-4" /> Kode akses Penyewa bersifat pribadi dan tidak ditampilkan kepada Pengelola.
    </p>

    <div class="mt-5 flex flex-wrap gap-2">
        <a href="{{ route('manager.schedule.index', ['tanggal' => LocalTime::toLocal($reservation->starts_at)->toDateString()]) }}" class="btn btn-secondary">
            <x-icon name="calendar" class="size-4" /> Lihat di jadwal
        </a>
    </div>
</div>

@if ($reservation->status !== 'cancelled' && $reservation->ends_at->gt(now('UTC')))
    <section class="card mt-6 max-w-3xl border-red-200 p-5" aria-labelledby="cancel-title">
        <h2 id="cancel-title" class="section-title text-red-800">Batalkan Reservasi</h2>
        <p class="mt-1 text-sm text-ink-muted">Pembatalan oleh Pengelola membutuhkan alasan, langsung mencabut kode akses aktif, dicatat di log audit, dan mengirim notifikasi kepada pemilik.</p>
        <form method="POST" action="{{ route('manager.reservations.cancel', $reservation) }}" class="mt-4 grid gap-3" data-confirm="Batalkan reservasi {{ $reservation->reference }} milik {{ $reservation->owner->name }}?">
            @csrf
            <div>
                <label for="alasan" class="label">Alasan pembatalan</label>
                <textarea id="alasan" name="alasan" rows="2" maxlength="500" required class="input" placeholder="Misal: Ruang digunakan untuk perbaikan darurat.">{{ old('alasan') }}</textarea>
                @error('alasan')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-danger w-fit">Batalkan Reservasi</button>
        </form>
    </section>
@endif
@endsection
