@php
    $navigation = [
        'Menu Utama' => [
            ['Dasbor', 'dashboard', 'dashboard', 'home'],
            ['Cari Ruang', 'rooms.index', 'rooms.*', 'search'],
            ['Reservasi Saya', 'reservations.index', 'reservations.*', 'calendar'],
            ['Kode Akses', 'tenant.access.index', 'tenant.access.*', 'key'],
            ['Laporan Saya', 'tenant.reports.index', 'tenant.reports.*', 'inbox'],
        ],
    ];
@endphp
<a href="{{ route('dashboard') }}" class="mb-5 flex items-center gap-2.5 px-3 text-white">
    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-brand"><x-icon name="door" class="size-5" /></span>
    <span class="font-semibold leading-tight">{{ config('app.name') }}</span>
</a>
<nav aria-label="Navigasi penyewa" class="flex flex-col gap-5">
    @foreach ($navigation as $group => $links)
        <div>
            <p class="px-3 pb-1.5 text-xs font-semibold text-slate-400">{{ $group }}</p>
            <ul class="flex flex-col gap-0.5">
                @foreach ($links as [$label, $routeName, $pattern, $icon])
                    <li>
                        <a href="{{ route($routeName) }}" class="nav-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-icon :name="$icon" class="size-4.5" />
                            <span class="flex-1">{{ $label }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
