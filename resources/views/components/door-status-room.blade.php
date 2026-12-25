@props(['room', 'showIncident' => false])
<div data-door-status-id="{{ $room->id }}" class="grid gap-2">
    <x-door-status :device="$room->activePairing?->device" />
    @if ($showIncident && $room->incidents->isNotEmpty())
        @php($incident = $room->incidents->first())
        <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-900" role="alert">
            <p class="font-semibold"><x-icon name="alert" class="inline size-3.5" /> Pintu belum ditutup</p>
            <p class="mt-0.5">Durasi: {{ $incident->elapsedLabel() }}. Selesai otomatis setelah sensor Hall membaca pintu tertutup.</p>
        </div>
    @endif
</div>
