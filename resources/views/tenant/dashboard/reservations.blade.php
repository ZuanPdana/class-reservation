@use('App\Services\LocalTime')
<div class="card flex h-full flex-col">
    <div class="flex items-center justify-between gap-2 border-b border-line p-4">
        <h2 id="my-reservations-title" class="section-title">Reservasi Saya</h2>
        <a href="{{ route('reservations.index') }}" class="text-sm font-semibold text-brand hover:underline">Lihat Semua</a>
    </div>
    @if ($myReservations->isEmpty())
        <div class="flex flex-1 flex-col items-center justify-center gap-2 p-6 text-center text-sm text-ink-muted">
            <x-icon name="calendar" class="size-8 text-slate-400" />
            <p>Belum ada reservasi mendatang.</p>
            <a href="{{ route('rooms.index') }}" class="btn btn-secondary btn-sm mt-1">Cari Ruang</a>
        </div>
    @else
        <ul class="divide-y divide-line">
            @foreach ($myReservations as $reservation)
                <li>
                    <a href="{{ route('reservations.show', $reservation) }}" class="block px-4 py-3 text-sm hover:bg-canvas">
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate font-semibold">{{ $reservation->room->name }}</span>
                            <x-state-badge :state="$reservation->stateLabel()" />
                        </div>
                        <p class="mt-0.5 text-xs text-ink-muted tabular-nums">{{ LocalTime::shortDate($reservation->starts_at) }} · {{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</p>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
