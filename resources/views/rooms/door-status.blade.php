<div data-door-status-id="{{ $room->id }}">
    <x-door-status :device="$room->activePairing?->device" />
</div>
