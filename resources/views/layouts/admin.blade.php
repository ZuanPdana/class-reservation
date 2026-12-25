<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') · {{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-[15px] text-ink antialiased">
    <a href="#konten" class="sr-only z-50 rounded-lg bg-white px-4 py-2 font-semibold focus:not-sr-only focus:fixed focus:left-3 focus:top-3">Lewati ke konten utama</a>

    @php
        $role = auth()->user()->role;
        $navPartial = match ($role) {
            'Pengelola' => 'layouts.partials.manager-nav',
            'Penyewa' => 'layouts.partials.tenant-nav',
            default => 'layouts.partials.admin-nav',
        };
        $notificationsIndexRoute = $role === 'Admin' ? route('admin.notifications.index') : route('notifications.index');
        $notificationsReadAllRoute = $role === 'Admin' ? route('admin.notifications.read-all') : route('notifications.read-all');
        $notificationReadRoute = fn ($id) => $role === 'Admin' ? route('admin.notifications.read', $id) : route('notifications.read', $id);
        $searchEndpoint = match ($role) {
            'Admin' => route('admin.search'),
            'Pengelola' => route('manager.search'),
            default => null,
        };
        $searchPlaceholder = $role === 'Admin'
            ? 'Cari pengguna, ruang, reservasi, perangkat'
            : 'Cari ruang, reservasi, penyewa';
    @endphp
    <div class="lg:flex">
        <aside class="sticky top-0 hidden h-dvh w-[232px] shrink-0 flex-col overflow-y-auto bg-sidebar px-3 py-4 lg:flex">
            @include($navPartial)
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-line bg-white px-3 sm:px-4 lg:gap-4 lg:px-6">
                <button type="button" class="btn btn-secondary px-2.5 lg:hidden" data-open-dialog="nav-drawer" aria-label="Buka menu navigasi">
                    <x-icon name="menu" />
                </button>

                @if ($searchEndpoint)
                <div x-data="globalSearch(@js($searchEndpoint))" class="relative min-w-0 max-w-xl flex-1" @click.outside="close()">
                    <label for="global-search" class="sr-only">{{ $searchPlaceholder }}</label>
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-muted" />
                    <input id="global-search" type="search" class="input pl-9" :placeholder="wide ? @js($searchPlaceholder) : 'Cari…'"
                        autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="global-search-results"
                        :aria-expanded="open.toString()" :aria-activedescendant="activeId" x-model="query"
                        @input.debounce.250ms="search()" @focus="reopen()" @keydown.down.prevent="move(1)"
                        @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()" @keydown.escape.prevent="close()">
                    <div id="global-search-results" role="listbox" aria-label="Hasil pencarian" x-show="open" x-cloak
                        class="card fixed inset-x-3 top-16 z-40 max-h-[70vh] overflow-y-auto p-2 shadow-lg sm:absolute sm:inset-x-auto sm:left-0 sm:top-auto sm:mt-1 sm:w-[36rem] sm:max-w-[calc(100vw-6rem)]">
                        <p x-show="loading" class="px-3 py-2 text-sm text-ink-muted" role="status">Mencari…</p>
                        <p x-show="!loading && failed" class="px-3 py-2 text-sm text-red-700" role="alert">
                            Pencarian gagal. <button type="button" class="font-semibold underline" @click="search()">Coba Lagi</button>
                        </p>
                        <p x-show="!loading && !failed && flat.length === 0" class="px-3 py-2 text-sm text-ink-muted" role="status">
                            Tidak ada hasil untuk “<span x-text="query"></span>”.
                        </p>
                        <template x-for="group in groups" :key="group.title">
                            <div role="group" :aria-label="group.title" x-show="!loading">
                                <p class="px-3 pt-2 text-xs font-semibold text-ink-muted" x-text="group.title"></p>
                                <template x-for="item in group.items" :key="item.key">
                                    <a role="option" :id="item.key" :href="item.url" :aria-selected="(item.key === activeId).toString()"
                                        class="block rounded-lg px-3 py-2 hover:bg-canvas" :class="item.key === activeId && 'bg-brand-soft'">
                                        <span class="block text-sm font-medium" x-text="item.label"></span>
                                        <span class="block text-xs text-ink-muted" x-text="item.detail"></span>
                                    </a>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
                @else
                <div class="min-w-0 flex-1">
                    <span class="truncate text-sm font-semibold text-ink-muted lg:hidden">{{ config('app.name') }}</span>
                </div>
                @endif

                <div class="ml-auto flex items-center gap-1.5 sm:gap-2">
                    @if ($isSimulation)
                        <span class="badge badge-warning" title="Transport MQTT simulasi aktif">Simulasi</span>
                    @endif

                    <div x-data="{ open: false }" class="relative" @click.outside="open = false" @keydown.escape="open = false; $refs.bell.focus()">
                        <button x-ref="bell" type="button" class="btn btn-secondary relative px-2.5" :aria-expanded="open.toString()"
                            aria-haspopup="true" @click="open = !open">
                            <x-icon name="bell" />
                            <span class="sr-only">Notifikasi, belum dibaca:</span>
                            <span @class(['absolute -right-1.5 -top-1.5 min-w-5 rounded-full bg-red-700 px-1 text-center text-xs font-bold text-white tabular-nums', 'hidden' => ! $unreadNotificationCount])
                                data-badge="notifications">{{ $unreadNotificationCount }}</span>
                        </button>
                        <div x-show="open" x-cloak class="card fixed inset-x-3 top-16 z-40 shadow-lg sm:absolute sm:inset-x-auto sm:right-0 sm:top-auto sm:mt-1 sm:w-[22rem]">
                            <div class="flex items-center justify-between gap-2 border-b border-line px-4 py-2.5">
                                <p class="font-semibold">Notifikasi</p>
                                @if ($unreadNotificationCount > 0)
                                    <form method="POST" action="{{ $notificationsReadAllRoute }}">
                                        @csrf
                                        <button type="submit" class="text-sm font-semibold text-brand hover:underline">Tandai semua dibaca</button>
                                    </form>
                                @endif
                            </div>
                            <ul class="max-h-96 overflow-y-auto">
                                @forelse ($recentNotifications as $notification)
                                    <li class="border-b border-line last:border-0">
                                        <form method="POST" action="{{ $notificationReadRoute($notification->id) }}">
                                            @csrf
                                            <button type="submit" class="block w-full px-4 py-2.5 text-left hover:bg-canvas">
                                                <span class="flex items-start gap-2">
                                                    <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-brand' => ! $notification->read_at, 'bg-transparent' => $notification->read_at])></span>
                                                    <span>
                                                        <span @class(['block text-sm', 'font-semibold' => ! $notification->read_at])>{{ $notification->data['title'] ?? 'Notifikasi' }}</span>
                                                        <span class="block text-xs text-ink-muted">{{ $notification->data['message'] ?? '' }}</span>
                                                        <span class="block text-xs text-ink-muted">{{ $notification->created_at->diffForHumans() }}{{ $notification->read_at ? '' : ' · belum dibaca' }}</span>
                                                    </span>
                                                </span>
                                            </button>
                                        </form>
                                    </li>
                                @empty
                                    <li class="px-4 py-4 text-sm text-ink-muted">Belum ada notifikasi.</li>
                                @endforelse
                            </ul>
                            <a href="{{ $notificationsIndexRoute }}" class="block border-t border-line px-4 py-2.5 text-center text-sm font-semibold text-brand hover:bg-canvas">Lihat semua notifikasi</a>
                        </div>
                    </div>

                    <div x-data="{ open: false }" class="relative" @click.outside="open = false" @keydown.escape="open = false; $refs.profile.focus()">
                        <button x-ref="profile" type="button" class="btn btn-secondary px-2 sm:px-3" :aria-expanded="open.toString()" aria-haspopup="true" @click="open = !open">
                            <x-icon name="user" class="size-4" />
                            <span class="hidden max-w-32 truncate sm:inline">{{ auth()->user()->name }}</span>
                            <span class="sr-only sm:hidden">Menu profil</span>
                            <x-icon name="chevron-down" class="hidden size-4 sm:block" />
                        </button>
                        <div x-show="open" x-cloak class="card absolute right-0 z-40 mt-1 w-52 p-1.5 shadow-lg">
                            <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-canvas">
                                <x-icon name="user" class="size-4" /> Profil Saya
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-canvas">
                                    <x-icon name="logout" class="size-4" /> Keluar
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <main id="konten" tabindex="-1" class="mx-auto max-w-[96rem] px-4 py-6 focus:outline-none lg:px-6">
                @include('layouts.partials.flash')
                @yield('content')
            </main>
        </div>
    </div>

    <dialog id="nav-drawer" class="nav-drawer bg-sidebar p-3 text-white" aria-label="Menu navigasi">
        <div class="flex justify-end">
            <button type="button" class="rounded-lg p-2 text-slate-300 hover:bg-white/10" data-close-dialog aria-label="Tutup menu">
                <x-icon name="x" />
            </button>
        </div>
        @include($navPartial)
    </dialog>

    <dialog id="confirm-dialog" class="card w-[min(28rem,calc(100vw-2rem))] p-6 shadow-xl" aria-labelledby="confirm-title" aria-describedby="confirm-message">
        <h2 id="confirm-title" class="text-lg font-semibold">Konfirmasi tindakan</h2>
        <p id="confirm-message" class="mt-2 text-sm text-ink-muted" data-confirm-message></p>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" data-close-dialog>Batal</button>
            <button type="button" class="btn btn-primary" data-confirm-accept>Ya, lanjutkan</button>
        </div>
    </dialog>
</body>
</html>
