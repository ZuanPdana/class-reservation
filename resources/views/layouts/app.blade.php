<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Reservasi Ruangan')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    @auth
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
                <a href="{{ route('dashboard') }}" class="font-bold text-slate-900">Reservasi Ruangan</a>
                <nav class="hidden items-center gap-5 text-sm md:flex" aria-label="Navigasi utama">
                    <a href="{{ route('dashboard') }}" class="hover:text-blue-700">Dasbor</a>
                    @if(auth()->user()->role === 'Penyewa')
                        <a href="{{ route('rooms.index') }}" class="hover:text-blue-700">Cari Ruang</a>
                        <a href="{{ route('reservations.index') }}" class="hover:text-blue-700">Reservasi Saya</a>
                    @endif
                </nav>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-slate-300 px-3 py-2 text-sm hover:bg-slate-100">Keluar</button>
                </form>
            </div>
        </header>
    @endauth

    <main class="mx-auto max-w-7xl px-4 py-8">
        @if(session('sukses'))
            <div class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                {{ session('sukses') }}
            </div>
        @endif
        @if(session('peringatan'))
            <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
                {{ session('peringatan') }}
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
