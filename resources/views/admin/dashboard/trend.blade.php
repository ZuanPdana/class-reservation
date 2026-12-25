@use('App\Services\LocalTime')
@php
    $presetLink = fn (int $days): string => '?'.http_build_query(array_merge(request()->query(), ['tren' => $days])).'#tren';
@endphp
<div class="card flex h-full flex-col p-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 id="trend-title" class="section-title">Tren Reservasi</h2>
            @if ($trend)
                <p class="text-sm text-ink-muted">{{ LocalTime::shortDate($trend[0]['date']) }} – {{ LocalTime::shortDate(end($trend)['date']) }} · tanggal mulai, WIB, tanpa pembatalan</p>
            @endif
        </div>
        <div class="flex rounded-lg border border-line p-0.5" role="group" aria-label="Rentang tren">
            @foreach ([7 => '7 Hari', 30 => '30 Hari'] as $days => $label)
                <a href="{{ $presetLink($days) }}" @class(['btn btn-sm', 'bg-brand-soft text-brand-strong' => $trendDays === $days]) @if ($trendDays === $days) aria-current="true" @endif data-focus-key="trend-{{ $days }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @if ($trend === null)
        <p class="mt-4 text-sm" role="alert">Data tren tidak dapat dimuat. <a class="font-semibold underline" href="?{{ http_build_query(request()->query()) }}">Coba Lagi</a></p>
    @else
        @php
            $highest = max(array_column($trend, 'count'));
            $step = max(1, (int) ceil($highest / 4));
            $axisMax = $step * 4;
            $total = array_sum(array_column($trend, 'count'));
        @endphp
        @if ($total === 0)
            <p class="mt-2 text-sm text-ink-muted">Belum ada reservasi pada rentang ini.</p>
        @endif
        <div class="mt-6 flex gap-2">
            <div class="flex h-40 flex-col justify-between text-right text-xs tabular-nums text-ink-muted" aria-hidden="true">
                <span class="-translate-y-2">{{ $axisMax }}</span><span>{{ $axisMax / 2 }}</span><span class="translate-y-2">0</span>
            </div>
            <div class="min-w-0 flex-1">
                <ol class="flex h-40 items-stretch gap-0.5 border-b border-l border-slate-300 pl-0.5 sm:gap-1" aria-label="Jumlah reservasi per tanggal mulai">
                    @foreach ($trend as $point)
                        <li class="flex min-w-0 flex-1">
                            <a href="{{ route('admin.reservations.index', ['mulai_tanggal' => $point['date']->toDateString()]) }}" class="group relative flex w-full items-end"
                                data-focus-key="bar-{{ $point['date']->toDateString() }}" aria-label="{{ LocalTime::date($point['date']) }}: {{ $point['count'] }} reservasi">
                                <span class="block w-full rounded-t bg-brand/75 group-hover:bg-brand group-focus-visible:bg-brand" style="height: {{ round($point['count'] / $axisMax * 100, 2) }}%"></span>
                                <span class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded bg-ink px-2 py-1 text-xs text-white group-hover:block group-focus-visible:block">
                                    {{ LocalTime::shortDate($point['date']) }}: {{ $point['count'] }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ol>
                <div class="mt-1 flex gap-0.5 pl-0.5 text-[11px] text-ink-muted sm:gap-1" aria-hidden="true">
                    @foreach ($trend as $point)
                        <span class="min-w-0 flex-1 whitespace-nowrap text-center tabular-nums">
                            {{ $trendDays === 7 || $loop->index % 5 === 0 ? $point['date']->isoFormat('D/M') : '' }}
                        </span>
                    @endforeach
                </div>
            </div>
        </div>

        <details class="mt-3 text-sm" data-key="trend-table">
            <summary class="cursor-pointer font-semibold text-brand" data-focus-key="trend-table">Lihat sebagai tabel</summary>
            <div class="table-wrap mt-2 max-h-64 overflow-y-auto" data-keep-scroll="trend-table">
                <table class="table">
                    <caption class="sr-only">Jumlah reservasi per tanggal mulai</caption>
                    <thead><tr><th scope="col">Tanggal</th><th scope="col">Reservasi</th></tr></thead>
                    <tbody>
                        @foreach ($trend as $point)
                            <tr>
                                <td><a class="hover:underline" href="{{ route('admin.reservations.index', ['mulai_tanggal' => $point['date']->toDateString()]) }}">{{ LocalTime::date($point['date']) }}</a></td>
                                <td class="tabular-nums">{{ $point['count'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</div>
