@use('App\Services\LocalTime')
<div class="px-6 pb-6">
    <p class="text-xs text-ink-muted">Reservasi</p>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-xl font-bold focus:outline-none" tabindex="-1" data-panel-heading>{{ $reservation->reference }}</h2>
        <x-state-badge :state="$reservation->stateLabel()" />
    </div>
    <dl class="mt-4 grid gap-2 text-sm">
        <div>
            <dt class="text-xs text-ink-muted">Ruangan</dt>
            <dd class="font-semibold">{{ $reservation->room->name }} ({{ $reservation->room->code }})</dd>
        </div>
        <div>
            <dt class="text-xs text-ink-muted">Pemilik</dt>
            <dd>{{ $reservation->owner->name }}</dd>
        </div>
        <div>
            <dt class="text-xs text-ink-muted">Jadwal</dt>
            <dd class="tabular-nums">{{ LocalTime::date($reservation->starts_at) }} · {{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</dd>
        </div>
        <div>
            <dt class="text-xs text-ink-muted">Mode akses</dt>
            <dd>{{ $reservation->access_mode === 'code' ? 'Kode TOTP' : 'Enter' }}</dd>
        </div>
    </dl>
    <p class="mt-3 text-xs text-ink-muted">Kode akses Penyewa bersifat pribadi dan tidak ditampilkan.</p>
    <a href="{{ route('manager.reservations.show', $reservation) }}" class="btn btn-secondary mt-5 w-full">Buka detail & tindakan</a>
</div>
