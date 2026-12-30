@use('App\Services\LocalTime')
@use('App\Services\RoomSchedule')
@php
    $mode = $scheduleMode ?? 'admin';
    $clock = fn (int $minutes): string => str_replace(':', '.', RoomSchedule::clock($minutes));
    $span = fn (array $segment): string => $clock($segment['start']).'–'.$clock($segment['end']);
    $position = fn (int $minutes): string => round($minutes / 1440 * 100, 4).'%';
    $availableActionLabel = match ($mode) {
        'manager' => 'Atur jadwal',
        default => 'Buat reservasi',
    };
    $bookingDetailUrl = fn ($reservation): string => match ($mode) {
        'manager' => route('manager.reservations.show', $reservation),
        'tenant' => route('reservations.show', $reservation),
        default => route('admin.reservations.show', $reservation),
    };
    $bookingPanelUrl = fn ($reservation): ?string => match ($mode) {
        'manager' => route('manager.reservations.panel', $reservation),
        'admin' => route('admin.reservations.panel', $reservation),
        default => null,
    };
@endphp

<p data-schedule-notice role="status" hidden class="mx-4 mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900"></p>

@if ($schedule === null)
    <div class="p-6 text-sm" role="alert">
        <p>Jadwal tidak dapat dimuat.</p>
        <a href="?{{ http_build_query(request()->query()) }}" class="btn btn-secondary mt-3">Coba Lagi</a>
    </div>
@elseif ($schedule['rows']->isEmpty())
    <p class="p-6 text-sm text-ink-muted">Tidak ada ruangan yang cocok dengan filter jadwal.</p>
@else
    @php
        [$windowStart, $windowEnd] = $schedule['window'];
        $scale = round(1440 / ($windowEnd - $windowStart), 4);
        $nowMinute = $schedule['nowMinute'];
        $dateLabel = LocalTime::date($schedule['date']);
    @endphp

    <div class="hidden md:block group-data-[view=list]/schedule:hidden">
        <div class="@container overflow-x-auto" data-timeline data-keep-scroll="timeline" data-window-start="{{ $windowStart }}" tabindex="0" aria-label="Garis waktu {{ $dateLabel }}. Geser ke samping untuk melihat jam lain.">
            <div class="relative w-[calc(var(--label)+(100cqw-var(--label))*var(--scale))] min-w-[calc(var(--label)+24*7rem)] [--label:11rem] @max-[38rem]:[--label:8rem]" style="--scale: {{ $scale }}">
                <div class="flex border-y border-line bg-slate-50">
                    <div class="sticky left-0 z-20 flex w-(--label) shrink-0 items-end border-r border-line bg-slate-50 px-3 pb-1 text-xs font-semibold text-ink-muted">Ruang</div>
                    <div class="relative h-10 flex-1" data-track data-current-minute="{{ $nowMinute }}" aria-hidden="true">
                        @for ($hour = 0; $hour < 24; $hour++)
                            <span class="absolute bottom-0 border-l border-line pb-1 pl-2 text-xs tabular-nums text-ink-muted" style="left: {{ $position($hour * 60) }}">{{ sprintf('%02d.00', $hour) }}</span>
                        @endfor
                    </div>
                </div>

                @foreach ($schedule['rows'] as $row)
                    @php $room = $row['room']; @endphp
                    <div class="flex border-b border-line" role="group" aria-label="{{ $room->name }}">
                        <div class="sticky left-0 z-20 w-(--label) shrink-0 border-r border-line bg-white px-3 py-2">
                            <p class="truncate text-[13px] font-semibold" title="{{ $room->name }}">{{ $room->name }}</p>
                            <p class="truncate text-xs text-ink-muted">{{ $room->code }} · {{ $room->building ?: $room->location }}</p>
                        </div>
                        <div class="relative h-14 flex-1">
                            @foreach ($row['segments'] as $segment)
                                @php $style = 'left: '.$position($segment['start']).'; width: calc('.$position($segment['end'] - $segment['start']).' - 2px)'; @endphp
                                @if ($segment['type'] === 'available')
                                    <a href="{{ $segment['url'] }}" class="seg seg-available justify-center" style="{{ $style }}" data-focus-key="slot-{{ $room->id }}-{{ $segment['start'] }}"
                                        aria-label="Tersedia {{ $span($segment) }} WIB di {{ $room->name }}. {{ $availableActionLabel }}." title="{{ $availableActionLabel }} {{ $span($segment) }} WIB">
                                        <x-icon name="plus" class="size-3.5" /><span class="truncate @max-[4.5rem]:hidden">Tersedia</span>
                                    </a>
                                @elseif (in_array($segment['type'], ['booked', 'ongoing'], true))
                                    @php
                                        $reservation = $segment['reservation'];
                                        $panelUrl = $bookingPanelUrl($reservation);
                                        $ownerDisplay = $mode === 'tenant' ? 'Reservasi Saya' : $reservation->owner->name;
                                    @endphp
                                    <a href="{{ $bookingDetailUrl($reservation) }}" class="seg {{ $segment['type'] === 'ongoing' ? 'seg-ongoing' : 'seg-booked' }} z-10" style="{{ $style }}"
                                        @if ($panelUrl) data-panel-url="{{ $panelUrl }}" aria-haspopup="dialog" @endif data-focus-key="booking-{{ $reservation->id }}"
                                        title="{{ $ownerDisplay }} · {{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}"
                                        aria-label="{{ $segment['label'] }} {{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}, {{ $room->name }}, {{ $ownerDisplay }}, {{ $reservation->reference }}">
                                        <x-icon :name="$segment['type'] === 'ongoing' ? 'wifi' : 'calendar'" class="size-3.5" />
                                        <span class="truncate @max-[2.5rem]:hidden">{{ $ownerDisplay }}</span>
                                    </a>
                                @else
                                    <button type="button" class="seg seg-{{ $segment['type'] }}" style="{{ $style }}" data-unavailable-reason="{{ $segment['reason'] }}"
                                        aria-disabled="true" data-focus-key="blocked-{{ $room->id }}-{{ $segment['start'] }}"
                                        aria-label="{{ $segment['label'] }} {{ $span($segment) }} WIB: {{ $segment['reason'] }}" title="{{ $segment['reason'] }}">
                                        @if ($segment['type'] === 'maintenance')<x-icon name="wrench" class="size-3.5" />@endif
                                        <span class="truncate @max-[3rem]:hidden">{{ ['outside' => 'Tutup', 'past' => 'Lewat'][$segment['type']] ?? $segment['label'] }}</span>
                                    </button>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach

                @if ($nowMinute !== null)
                    <div class="pointer-events-none absolute inset-y-0 z-10" style="left: calc(var(--label) + (100% - var(--label)) * {{ round($nowMinute / 1440, 5) }})">
                        <div class="h-full w-0.5 bg-red-600"></div>
                        <span class="absolute left-0 top-0.5 whitespace-nowrap rounded-r bg-red-600 px-1.5 text-[11px] font-semibold leading-4 text-white tabular-nums">Sekarang {{ $clock($nowMinute) }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="flex flex-col gap-2 p-3 md:hidden group-data-[view=list]/schedule:flex">
        @foreach ($schedule['rows'] as $row)
            @php
                $room = $row['room'];
                $segments = collect($row['segments']);
                $bookedCount = $segments->whereIn('type', ['booked', 'ongoing'])->count();
                $freeCount = $segments->where('type', 'available')->count();
                $outside = $segments->where('type', 'outside')->map($span)->join(', ');
            @endphp
            <details class="rounded-lg border border-line" data-key="agenda-{{ $room->id }}" @if ($loop->first) open @endif>
                <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2 px-3 py-2.5" data-focus-key="agenda-{{ $room->id }}">
                    <span class="font-semibold">{{ $room->name }} <span class="font-normal text-ink-muted">· {{ $room->building ?: $room->location }}</span></span>
                    <span class="text-xs text-ink-muted">{{ $bookedCount }} reservasi · {{ $freeCount }} slot tersedia</span>
                </summary>
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($segments->where('type', '!=', 'outside') as $segment)
                        <li class="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 py-2 text-sm">
                            <span class="w-[5.75rem] shrink-0 text-[13px] tabular-nums">{{ $span($segment) }}</span>
                            @if ($segment['type'] === 'available')
                                <span class="badge badge-brand"><x-icon name="plus" class="size-3.5" />Tersedia</span>
                                <a href="{{ $segment['url'] }}" class="btn btn-secondary btn-sm ml-auto px-2 text-xs sm:px-3 sm:text-sm" data-focus-key="agenda-slot-{{ $room->id }}-{{ $segment['start'] }}"
                                    aria-label="{{ $availableActionLabel }} {{ $room->name }} {{ $span($segment) }} WIB">{{ $mode === 'manager' ? 'Atur Jadwal' : 'Buat Reservasi' }}</a>
                            @elseif (in_array($segment['type'], ['booked', 'ongoing'], true))
                                @php
                                    $reservation = $segment['reservation'];
                                    $panelUrl = $bookingPanelUrl($reservation);
                                    $ownerDisplay = $mode === 'tenant' ? 'Reservasi Saya' : $reservation->owner->name;
                                @endphp
                                <span class="badge {{ $segment['type'] === 'ongoing' ? 'badge-brand' : 'badge-info' }}">
                                    <x-icon :name="$segment['type'] === 'ongoing' ? 'wifi' : 'calendar'" class="size-3.5" />{{ $segment['label'] }}
                                </span>
                                <span class="order-last w-full truncate sm:order-none sm:w-auto sm:min-w-0 sm:flex-1">{{ $ownerDisplay }} <span class="text-ink-muted">· {{ $reservation->reference }}</span></span>
                                <a href="{{ $bookingDetailUrl($reservation) }}" class="btn btn-secondary btn-sm ml-auto" @if ($panelUrl) data-panel-url="{{ $panelUrl }}" aria-haspopup="dialog" @endif
                                    data-focus-key="agenda-booking-{{ $reservation->id }}" aria-label="Detail reservasi {{ $reservation->reference }}">Detail</a>
                            @else
                                <span @class(['badge', 'badge-warning' => $segment['type'] === 'maintenance', 'badge-neutral' => $segment['type'] !== 'maintenance'])>
                                    <x-icon :name="$segment['type'] === 'maintenance' ? 'wrench' : 'ban'" class="size-3.5" />{{ $segment['label'] }}
                                </span>
                                <span class="w-full text-xs text-ink-muted sm:w-auto sm:min-w-0 sm:flex-1 sm:text-sm">{{ $segment['reason'] }}</span>
                            @endif
                        </li>
                    @endforeach
                    @if ($outside !== '')
                        <li class="px-3 py-2 text-xs text-ink-muted">Di luar jam operasional: {{ $outside }} WIB</li>
                    @endif
                </ul>
            </details>
        @endforeach
    </div>
@endif
