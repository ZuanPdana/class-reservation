@php
    $navigation = [
        'Operasional' => [
            ['Dasbor', 'dashboard', 'dashboard', 'home', null],
            ['Ruang', 'manager.rooms.index', 'manager.rooms.*', 'door', null],
            ['Kategori Ruang', 'manager.categories.index', 'manager.categories.*', 'list', null],
            ['Jadwal Ruang', 'manager.schedule.index', 'manager.schedule.*', 'calendar', null],
            ['Reservasi', 'manager.reservations.index', 'manager.reservations.*', 'history', null],
        ],
        'Akses & Pengawasan' => [
            ['Hak Akses Penyewa', 'manager.grants.index', 'manager.grants.*', 'user-check', null],
            ['Pemantauan Pintu', 'manager.doors.index', 'manager.doors.*', 'wifi', $doorAlertCount ?? 0],
            ['Log Penggunaan', 'manager.logs.index', 'manager.logs.*', 'search', null],
            ['Laporan Masuk', 'manager.reports.index', 'manager.reports.*', 'inbox', $openReportCount ?? 0],
        ],
    ];
@endphp
<a href="{{ route('dashboard') }}" class="mb-5 flex items-center gap-2.5 px-3 text-white">
    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-brand"><x-icon name="door" class="size-5" /></span>
    <span class="font-semibold leading-tight">{{ config('app.name') }}</span>
</a>
<nav aria-label="Navigasi pengelola" class="flex flex-col gap-5">
    @foreach ($navigation as $group => $links)
        <div>
            <p class="px-3 pb-1.5 text-xs font-semibold text-slate-400">{{ $group }}</p>
            <ul class="flex flex-col gap-0.5">
                @foreach ($links as [$label, $routeName, $pattern, $icon, $count])
                    <li>
                        <a href="{{ route($routeName) }}" class="nav-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-icon :name="$icon" class="size-4.5" />
                            <span class="flex-1">{{ $label }}</span>
                            @if ($pattern === 'manager.reports.*')
                                <span @class(['badge bg-amber-300 text-ink tabular-nums', 'hidden' => ! $count]) data-badge="reports">{{ $count }}</span>
                                <span class="sr-only">laporan baru</span>
                            @elseif ($pattern === 'manager.doors.*')
                                <span @class(['badge bg-red-400 text-white tabular-nums', 'hidden' => ! $count]) data-badge="doors">{{ $count }}</span>
                                <span class="sr-only">peringatan pintu</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
