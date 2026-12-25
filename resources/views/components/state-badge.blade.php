@props(['state'])
@php
    [$class, $icon] = match ($state) {
        'Berlangsung' => ['badge-brand', 'wifi'],
        'Dikonfirmasi' => ['badge-info', 'calendar'],
        'Dibatalkan' => ['badge-danger', 'ban'],
        default => ['badge-neutral', 'check'],
    };
@endphp
<span {{ $attributes->merge(['class' => 'badge '.$class]) }}><x-icon :name="$icon" class="size-3.5" />{{ $state }}</span>
