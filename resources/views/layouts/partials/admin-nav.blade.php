@php
    $navigation = [
        'Operasional' => [
            ['Dasbor', 'dashboard', 'dashboard', 'home', null],
            ['Jadwal Ruang', 'admin.schedule.index', 'admin.schedule.*', 'calendar', null],
            ['Reservasi', 'admin.reservations.index', 'admin.reservations.*', 'list', null],
        ],
        'Administrasi' => [
            ['Pengguna', 'admin.users.index', 'admin.users.*', 'users', null],
            ['Cakupan Pengelola', 'admin.scopes.index', 'admin.scopes.*', 'user-check', null],
            ['Laporan Masuk', 'admin.reports.index', 'admin.reports.*', 'inbox', $openReportCount],
        ],
        'Sistem' => [
            ['Perangkat IoT', 'admin.devices.index', 'admin.devices.*', 'chip', null],
            ['Pengaturan EMQX', 'admin.emqx.show', 'admin.emqx.*', 'sliders', null],
            ['Log Aktivitas', 'admin.activity.index', 'admin.activity.*', 'history', null],
        ],
    ];
@endphp
<a href="{{ route('dashboard') }}" class="mb-5 flex items-center gap-2.5 px-3 text-white">
    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-brand"><x-icon name="door" class="size-5" /></span>
    <span class="font-semibold leading-tight">{{ config('app.name') }}</span>
</a>
<nav aria-label="Navigasi admin" class="flex flex-col gap-5">
    @foreach ($navigation as $group => $links)
        <div>
            <p class="px-3 pb-1.5 text-xs font-semibold text-slate-400">{{ $group }}</p>
            <ul class="flex flex-col gap-0.5">
                @foreach ($links as [$label, $routeName, $pattern, $icon, $count])
                    <li>
                        <a href="{{ route($routeName) }}" class="nav-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-icon :name="$icon" class="size-4.5" />
                            <span class="flex-1">{{ $label }}</span>
                            @if ($pattern === 'admin.reports.*')
                                <span @class(['badge bg-amber-300 text-ink tabular-nums', 'hidden' => ! $count]) data-badge="reports">{{ $count }}</span>
                                <span class="sr-only">laporan baru</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
