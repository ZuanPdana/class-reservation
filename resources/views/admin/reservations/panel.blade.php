<div class="px-6 pb-6">
    <p class="text-xs text-ink-muted">Reservasi</p>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-xl font-bold focus:outline-none" tabindex="-1" data-panel-heading>{{ $reservation->reference }}</h2>
        <x-state-badge :state="$reservation->stateLabel()" />
    </div>
    <div class="mt-4">
        @include('admin.reservations.details')
    </div>
    <a href="{{ route('admin.reservations.show', $reservation) }}" class="btn btn-secondary mt-5 w-full">Buka halaman detail</a>
</div>
