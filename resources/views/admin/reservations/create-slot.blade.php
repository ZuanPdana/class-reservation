@extends('layouts.admin')

@section('title', 'Pilih Jadwal')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Buat Reservasi</h1>
<div class="mt-3"><x-booking-steps :current="2" /></div>

<div class="card mt-4 max-w-3xl p-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm">Penyewa: <span class="font-semibold">{{ $tenant->name }}</span> <span class="text-ink-muted">· {{ $tenant->email }}</span></p>
        <a href="{{ route('admin.reservations.create', ['ruang' => $room?->id, 'tanggal' => $date->toDateString(), 'mulai' => $start, 'durasi' => $duration]) }}" class="text-sm font-semibold text-brand hover:underline">Ganti Penyewa</a>
    </div>

    @if ($ineligibleRoom)
        <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">
            {{ $tenant->name }} belum memiliki izin untuk {{ $ineligibleRoom->name }} (kategori {{ $ineligibleRoom->category->name }}), atau ruangan tidak aktif. Izin kategori diberikan oleh Pengelola. Pilih ruangan lain.
        </p>
    @endif

    @if ($rooms->isEmpty())
        <p class="mt-4 text-sm text-ink-muted">Penyewa ini belum memiliki izin kategori untuk ruangan aktif mana pun. Izin kategori diberikan oleh Pengelola ruangan.</p>
    @else
        <form method="GET" action="{{ route('admin.reservations.slot') }}" class="mt-4 grid gap-4">
            <input type="hidden" name="penyewa" value="{{ $tenant->id }}">
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label for="ruang" class="label">Ruangan</label>
                    <select id="ruang" name="ruang" class="input" data-autosubmit required>
                        @if (! $room)
                            <option value="">Pilih ruangan</option>
                        @endif
                        @foreach ($rooms as $option)
                            <option value="{{ $option->id }}" @selected($room?->id === $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    @error('ruangan')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="tanggal" class="label">Tanggal</label>
                    <input id="tanggal" type="date" name="tanggal" class="input" value="{{ $date->toDateString() }}" min="{{ LocalTime::now()->toDateString() }}" data-autosubmit required>
                </div>
                <div>
                    <label for="durasi" class="label">Durasi (menit)</label>
                    <select id="durasi" name="durasi" class="input" data-autosubmit>
                        @foreach (collect(range(15, $room?->max_duration_minutes ?? 120, 15))->push($duration)->unique()->sort() as $minutes)
                            <option value="{{ $minutes }}" @selected($duration === $minutes)>{{ $minutes }} menit</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-secondary w-fit">Tampilkan Slot</button>

            @if ($room)
                @if (session('alternatif'))
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3">
                        <p class="text-sm font-semibold text-amber-900">Slot terdekat yang tersedia:</p>
                        <p class="mt-2 flex flex-wrap gap-2">
                            @forelse (session('alternatif') as $alternative)
                                <a class="btn btn-secondary btn-sm tabular-nums" href="{{ route('admin.reservations.slot', ['penyewa' => $tenant->id, 'ruang' => $room->id, 'tanggal' => $date->toDateString(), 'durasi' => $duration, 'mulai' => $alternative]) }}">{{ str_replace(':', '.', $alternative) }}</a>
                            @empty
                                <span class="text-sm text-amber-900">Tidak ada slot lain pada tanggal ini.</span>
                            @endforelse
                        </p>
                    </div>
                @endif

                <fieldset>
                    <legend class="label">Waktu mulai tersedia · {{ LocalTime::date($date) }} (WIB)</legend>
                    @if ($startTimes === [])
                        <p class="rounded-lg border border-line bg-canvas px-3 py-2 text-sm text-ink-muted">{{ $reason }}</p>
                    @else
                        @if ($start && ! in_array($start, $startTimes, true))
                            <p class="mb-2 text-sm text-amber-800">Waktu {{ str_replace(':', '.', $start) }} tidak tersedia untuk durasi ini. Pilih waktu lain.</p>
                        @endif
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                            @foreach ($startTimes as $time)
                                <label class="cursor-pointer rounded-lg border border-slate-300 px-2 py-2 text-center text-sm tabular-nums has-checked:border-brand has-checked:bg-brand-soft has-checked:font-semibold has-focus-visible:outline-2 has-focus-visible:outline-brand">
                                    <input type="radio" name="mulai" value="{{ $time }}" class="sr-only" @checked($start === $time)>
                                    {{ str_replace(':', '.', $time) }}
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @error('mulai')<p class="field-error">{{ $message }}</p>@enderror
                </fieldset>

                @if ($startTimes !== [])
                    <button type="submit" class="btn btn-primary w-fit" formaction="{{ route('admin.reservations.confirm') }}">
                        Lanjut ke Konfirmasi <x-icon name="arrow-right" class="size-4" />
                    </button>
                @endif
            @endif
        </form>
    @endif
</div>
@endsection
