@extends('layouts.admin')

@section('title', 'Dasbor Admin')

@section('content')
@use('App\Services\LocalTime')
<div x-data="liveDashboard(@js(route('admin.dashboard.data')), @js($refreshedAt))" class="flex flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">Dasbor Admin</h1>
            <p class="text-sm text-ink-muted">{{ LocalTime::date(now()) }} · WIB</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <p class="mr-1 text-xs text-ink-muted tabular-nums" role="status" aria-live="polite">
                <span x-show="!failed">Data diperbarui <span x-text="refreshedAt">{{ $refreshedAt }}</span> WIB</span>
                <span x-show="failed" x-cloak class="font-semibold text-red-700">Data terakhir diperbarui <span x-text="refreshedAt"></span> WIB</span>
            </p>
            <a href="{{ request()->fullUrl() }}" class="btn btn-secondary" @click.prevent="refresh()" :aria-busy="busy.toString()">
                <x-icon name="refresh" class="size-4" ::class="busy && 'animate-spin'" />
                <span x-text="failed ? 'Coba Lagi' : 'Perbarui'">Perbarui</span>
            </a>
            <div x-data="{ open: false }" class="relative" @click.outside="open = false" @keydown.escape="open = false; $refs.add.focus()">
                <button x-ref="add" type="button" class="btn btn-secondary" :aria-expanded="open.toString()" aria-haspopup="true" @click="open = !open">
                    <x-icon name="plus" class="size-4" /> Tambah <x-icon name="chevron-down" class="size-4" />
                </button>
                <div x-show="open" x-cloak class="card absolute left-0 z-20 mt-1 w-56 p-1.5 shadow-lg sm:left-auto sm:right-0">
                    <a href="{{ route('admin.users.create') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-canvas"><x-icon name="users" class="size-4" /> Tambah Pengguna</a>
                    <a href="{{ route('admin.devices.index') }}#daftarkan" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-canvas"><x-icon name="chip" class="size-4" /> Daftarkan Perangkat</a>
                </div>
            </div>
            <a href="{{ route('admin.reservations.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Reservasi</a>
        </div>
    </div>

    <div x-show="failed" x-cloak class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
        Data terbaru gagal dimuat. Tampilan terakhir tetap ditampilkan. <button type="button" class="font-semibold underline" @click="refresh()">Coba Lagi</button>
    </div>

    <section aria-labelledby="door-status-title">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h2 id="door-status-title" class="section-title">Status Pintu</h2>
                <p class="text-xs text-ink-muted">Konektivitas dan pembacaan sensor Hall diperbarui otomatis setiap 5 detik.</p>
            </div>
        </div>
        <x-live-door-status :url="route('door-status.dashboard')">
            @include('components.door-status-list', ['rooms' => $doorRooms, 'showIncidents' => false])
        </x-live-door-status>
    </section>

    <div data-region="metrics">
        @include('admin.dashboard.metrics')
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
        <section class="min-w-0 lg:col-span-8" aria-labelledby="schedule-title">
            <div data-region="schedule-frame" data-fragment-url="{{ route('admin.schedule.fragment') }}">
                @include('admin.schedule.frame')
            </div>
        </section>
        <section class="min-w-0 lg:col-span-4" aria-labelledby="queue-title">
            <div data-region="queue" class="h-full">
                @include('admin.dashboard.queue')
            </div>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
        <section id="tren" class="min-w-0 scroll-mt-20 lg:col-span-7" aria-labelledby="trend-title">
            <div data-region="trend" class="h-full">
                @include('admin.dashboard.trend')
            </div>
        </section>
        <section class="min-w-0 lg:col-span-5" aria-labelledby="activity-title">
            <div data-region="activity" class="h-full">
                @include('admin.dashboard.activity')
            </div>
        </section>
    </div>
</div>

@include('admin.schedule.panel')
@endsection
