@extends('layouts.admin')

@section('title', 'Reservasi '.$reservation->reference)

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('reservations.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline">
    <x-icon name="chevron-left" class="size-4" /> Kembali ke Reservasi Saya
</a>

<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="page-title">{{ $reservation->reference }}</h1>
    <x-state-badge :state="$reservation->stateLabel()" />
</div>

<div class="mt-4 grid max-w-4xl gap-6 lg:grid-cols-12">
    <section class="card p-5 lg:col-span-7">
        <h2 class="section-title">Detail Reservasi</h2>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-[8.5rem_1fr]">
            <dt class="text-ink-muted">Ruangan</dt>
            <dd class="font-semibold">{{ $reservation->room->name }} <span class="font-normal text-ink-muted">({{ $reservation->room->code }})</span></dd>
            <dt class="text-ink-muted">Kategori</dt>
            <dd>{{ $reservation->room->category?->name ?? '—' }}</dd>
            <dt class="text-ink-muted">Lokasi</dt>
            <dd>{{ $reservation->room->building ?: $reservation->room->location ?: '—' }}</dd>
            <dt class="text-ink-muted">Jadwal</dt>
            <dd class="tabular-nums">{{ LocalTime::date($reservation->starts_at) }}<br>{{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</dd>
            <dt class="text-ink-muted">Mode akses</dt>
            <dd><span class="badge badge-neutral">{{ $reservation->access_mode === 'code' ? 'Kode TOTP (6 digit + Enter)' : 'Mode Enter' }}</span></dd>
            @if ($reservation->initiator)
                <dt class="text-ink-muted">Dibuat oleh</dt>
                <dd>{{ $reservation->initiator->name }} (dibantu)</dd>
            @endif
            @if ($reservation->status === 'cancelled')
                <dt class="text-ink-muted">Pembatalan</dt>
                <dd>{{ $reservation->cancellation_reason ?: 'Dibatalkan' }} {{ $reservation->cancelled_at ? '· '.LocalTime::dateTime($reservation->cancelled_at) : '' }}</dd>
            @endif
        </dl>

        <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-4">
            <a href="{{ route('tenant.access.index') }}" class="btn btn-secondary"><x-icon name="key" class="size-4" /> Halaman Kode Akses</a>
            <a href="{{ route('tenant.reports.create', ['ruang' => $reservation->room_id, 'reservasi' => $reservation->id]) }}" class="btn btn-secondary"><x-icon name="inbox" class="size-4" /> Laporkan Kendala</a>
        </div>
    </section>

    <section class="card p-5 lg:col-span-5" aria-labelledby="access-panel-title">
        <h2 id="access-panel-title" class="section-title">Akses Pintu</h2>
        @if ($grant && $accessStatus)
            <div class="mt-3" x-data="accessCodeCard(
                @js(route('tenant.access.code', $grant)),
                @js($accessStatus['state']),
                @js($accessStatus['label']),
                @js($accessStatus['message'])
            )">
                <div class="flex items-center justify-between gap-2">
                    <span class="badge" :class="{
                        'badge-brand': ['active_code', 'active_enter'].includes(state),
                        'badge-warning': ['not_yet_active', 'code_used'].includes(state),
                        'badge-danger': ['cancelled', 'revoked', 'disconnected', 'expired'].includes(state),
                        'badge-neutral': !['active_code', 'active_enter', 'not_yet_active', 'code_used', 'cancelled', 'revoked', 'disconnected', 'expired'].includes(state),
                    }" x-text="label">{{ $accessStatus['label'] }}</span>
                    <button type="button" class="text-xs font-semibold text-brand hover:underline" @click="refresh()">Segarkan</button>
                </div>

                <p class="mt-2 text-sm text-ink-muted" x-text="message">{{ $accessStatus['message'] }}</p>

                <template x-if="code && ['active_code', 'active_enter'].includes(state)">
                    <div class="mt-4 rounded-xl border border-brand/30 bg-brand-soft p-4 text-center">
                        <p class="text-xs font-semibold uppercase tracking-wide text-brand-strong">Kode Akses Anda</p>
                        <p class="mt-1 font-mono text-4xl font-bold tracking-[0.28em] text-ink tabular-nums" x-text="code"></p>
                        <p class="mt-2 text-xs text-ink-muted tabular-nums">Berganti dalam <strong x-text="secondsRemaining"></strong> detik</p>
                    </div>
                </template>

                <template x-if="failed">
                    <p class="mt-3 text-xs text-red-700" role="alert">Gagal memuat status akses terbaru. <button type="button" class="font-semibold underline" @click="refresh()">Coba Lagi</button></p>
                </template>
            </div>
        @else
            <p class="mt-2 text-sm text-ink-muted">Tidak ada kredensial akses untuk reservasi ini.</p>
        @endif
    </section>
</div>

@if ($reservation->status === 'confirmed' && $reservation->starts_at->isFuture())
    <section class="card mt-6 max-w-4xl border-red-200 p-5" aria-labelledby="cancel-title">
        <h2 id="cancel-title" class="section-title text-red-800">Batalkan Reservasi</h2>
        <p class="mt-1 text-sm text-ink-muted">Pembatalan hanya tersedia sebelum waktu mulai. Slot akan segera dilepas dan kode akses dibatalkan.</p>
        <form method="POST" action="{{ route('reservations.cancel', $reservation) }}" class="mt-3 flex flex-wrap items-end gap-3" data-confirm="Batalkan reservasi {{ $reservation->reference }} di {{ $reservation->room->name }}?">
            @csrf
            <div class="min-w-56 flex-1">
                <label for="alasan" class="label">Alasan pembatalan (opsional)</label>
                <input id="alasan" name="alasan" type="text" maxlength="500" class="input" placeholder="Misal: Jadwal berubah">
            </div>
            <button type="submit" class="btn btn-danger">Batalkan Reservasi</button>
        </form>
    </section>
@elseif ($reservation->status === 'confirmed' && $reservation->ends_at->isFuture())
    <section class="card mt-6 max-w-4xl border-red-200 p-5" aria-labelledby="finish-title">
        <h2 id="finish-title" class="section-title text-red-800">Akhiri Reservasi</h2>
        <p class="mt-1 text-sm">Untuk mengakhiri reservasi dari keypad, masukkan <strong>{{ \App\Services\AccessService::FINISH_CODE }}</strong> lalu tekan Enter. @if ($reservation->access_mode === 'code')Kode akses pertama harus sudah terverifikasi.@endif</p>
        <p class="mt-1 text-sm text-ink-muted">Pastikan semua orang sudah keluar. Akses pintu akan berakhir sekarang dan sisa waktu bisa dipesan kembali.</p>
        <form method="POST" action="{{ route('reservations.finish', $reservation) }}" class="mt-3" data-confirm="Akhiri reservasi {{ $reservation->reference }} di {{ $reservation->room->name }} sekarang? Akses pintu akan langsung berakhir.">
            @csrf
            <button type="submit" class="btn btn-danger">Akhiri Reservasi</button>
        </form>
    </section>
@endif
@endsection
