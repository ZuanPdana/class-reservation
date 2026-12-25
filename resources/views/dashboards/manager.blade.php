@extends('layouts.admin')

@section('title', 'Dasbor Pengelola')

@section('content')
@use('App\Services\LocalTime')
<div x-data="liveDashboard(@js(route('manager.dashboard.data')), @js($refreshedAt))" class="flex flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">Dasbor Pengelola</h1>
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
            <a href="{{ route('manager.rooms.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Ruang</a>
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
        @include('manager.dashboard.metrics')
    </div>

    <div class="grid gap-6 lg:grid-cols-12">
        <section class="min-w-0 lg:col-span-8" aria-labelledby="schedule-title">
            <div data-region="schedule-frame" data-fragment-url="{{ route('manager.schedule.fragment') }}">
                @include('admin.schedule.frame')
            </div>
        </section>
        <section class="min-w-0 lg:col-span-4" aria-labelledby="queue-title">
            <div data-region="queue" class="h-full">
                @include('admin.dashboard.queue')
            </div>
        </section>
    </div>

    <section aria-labelledby="activity-title">
        <div data-region="activity">
            @include('manager.dashboard.activity')
        </div>
    </section>
</div>

@include('admin.schedule.panel')
@endsection
