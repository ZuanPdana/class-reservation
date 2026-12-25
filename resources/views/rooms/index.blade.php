@extends('layouts.admin')

@section('title', 'Cari Ruang')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Cari Ruang</h1>
<p class="text-sm text-ink-muted">Hanya ruangan dari kategori yang saat ini diberikan kepada Anda yang ditampilkan. Semua waktu dalam WIB.</p>

@if (! $hasCategories)
    <div class="card mt-4 p-8 text-center text-sm">
        <x-icon name="info" class="mx-auto size-10 text-amber-600" />
        <p class="mt-3 text-base font-semibold">Anda belum memiliki akses kategori ruang. Hubungi pengelola untuk mendapatkan akses.</p>
    </div>
@else
    <form method="GET" class="card mt-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6" role="search">
        <div class="sm:col-span-2">
            <label class="label" for="q">Kata kunci</label>
            <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="input" placeholder="Nama, kode, atau gedung">
        </div>
        <div>
            <label class="label" for="tanggal">Tanggal</label>
            <input id="tanggal" type="date" name="tanggal" value="{{ $filters['tanggal'] }}" class="input">
        </div>
        <div>
            <label class="label" for="mulai">Mulai</label>
            <input id="mulai" type="time" name="mulai" value="{{ $filters['mulai'] }}" class="input">
        </div>
        <div>
            <label class="label" for="selesai">Selesai</label>
            <input id="selesai" type="time" name="selesai" value="{{ $filters['selesai'] }}" class="input">
        </div>
        <div>
            <label class="label" for="kapasitas">Kapasitas min.</label>
            <input id="kapasitas" type="number" min="1" name="kapasitas" value="{{ $filters['kapasitas'] }}" class="input" placeholder="Misal: 20">
        </div>
        <div class="sm:col-span-2">
            <label class="label" for="kategori">Kategori</label>
            <select id="kategori" name="kategori" class="input">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($filters['kategori'] === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="label" for="lokasi">Lokasi</label>
            <select id="lokasi" name="lokasi" class="input">
                <option value="">Semua lokasi</option>
                @foreach ($locations as $location)
                    <option value="{{ $location }}" @selected($filters['lokasi'] === $location)>{{ $location }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2 sm:col-span-2">
            <button type="submit" class="btn btn-primary flex-1">Terapkan Filter</button>
            <a href="{{ route('rooms.index') }}" class="btn btn-secondary">Atur Ulang Filter</a>
        </div>
    </form>

    @if ($rooms->isEmpty())
        <div class="card mt-4 p-8 text-center text-sm text-ink-muted">
            <p class="font-semibold text-ink">Tidak ada ruangan yang sesuai dengan filter pencarian Anda.</p>
            <a href="{{ route('rooms.index') }}" class="btn btn-secondary mt-3">Atur Ulang Filter</a>
        </div>
    @else
        <x-live-door-status :url="route('door-status.dashboard')">
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($rooms as $room)
                @php
                    $exc = $room->scheduleExceptions->first();
                @endphp
                <article class="card flex flex-col gap-3 p-5">
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-brand-strong">{{ $room->category?->name }}</span>
                            <span class="badge badge-neutral">{{ $room->access_mode === 'code' ? 'Kode TOTP' : 'Mode Enter' }}</span>
                        </div>
                        <h2 class="mt-1 text-lg font-semibold">{{ $room->name }}</h2>
                        <p class="text-xs text-ink-muted">
                            {{ $room->code }} · {{ $room->building ?: $room->location ?: 'Lokasi belum ditentukan' }}
                            @if ($room->capacity) · Kapasitas {{ $room->capacity }} orang @endif
                        </p>
                    </div>
                    <x-door-status-room :room="$room" />
                    @if ($room->description)
                        <p class="text-sm text-ink-muted">{{ \Illuminate\Support\Str::limit($room->description, 110) }}</p>
                    @endif
                    <div class="text-xs text-ink-muted">
                        @if ($exc?->is_closed)
                            <span class="badge badge-danger">Ditutup: {{ $exc->reason }}</span>
                        @elseif ($exc && $exc->starts_at && $exc->ends_at)
                            Jam khusus: {{ substr((string) $exc->starts_at, 0, 5) }}–{{ substr((string) $exc->ends_at, 0, 5) }} WIB
                        @elseif ($room->operatingHours->isNotEmpty())
                            Jam buka: {{ $room->operatingHours->map(fn ($h) => substr((string) $h->starts_at, 0, 5).'–'.substr((string) $h->ends_at, 0, 5))->join(', ') }} WIB
                        @else
                            Tutup pada tanggal yang dipilih
                        @endif
                        <span class="block mt-1">Durasi maks. {{ $room->max_duration_minutes }} menit @if ($room->daily_booking_limit) · Kuota {{ $room->daily_booking_limit }}/hari @endif</span>
                    </div>
                    <a href="{{ route('reservations.create', array_filter(['room' => $room->id, 'tanggal' => $filters['tanggal'], 'mulai' => $filters['mulai']])) }}" class="btn btn-primary mt-auto w-full">
                        Lihat Slot & Pesan
                    </a>
                </article>
            @endforeach
        </div>
        </x-live-door-status>

        @if ($scheduleData)
            <section class="mt-6" aria-labelledby="schedule-title">
                <div data-region="schedule-frame" data-fragment-url="{{ route('tenant.schedule.fragment') }}">
                    @include('admin.schedule.frame', $scheduleData)
                </div>
            </section>
        @endif
    @endif
@endif
@endsection
