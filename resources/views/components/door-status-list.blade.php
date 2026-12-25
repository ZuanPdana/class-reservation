<div data-door-status-list class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
    @forelse ($rooms as $room)
        <article class="card flex flex-col gap-2 p-4">
            <div>
                <h3 class="font-semibold">{{ $room->name }}</h3>
                <p class="text-xs text-ink-muted">{{ $room->code }} &middot; {{ $room->building ?: $room->location ?: 'Lokasi belum ditentukan' }}</p>
            </div>
            <x-door-status-room :room="$room" :show-incident="$showIncidents" />
        </article>
    @empty
        <p class="card p-4 text-sm text-ink-muted sm:col-span-2 xl:col-span-3">Belum ada ruangan dalam cakupan Anda.</p>
    @endforelse
</div>
