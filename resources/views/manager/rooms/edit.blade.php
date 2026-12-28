@extends('layouts.admin')

@section('title', 'Ubah '.$room->name)

@section('content')
<a href="{{ route('manager.rooms.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke daftar ruang</a>
<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="page-title">{{ $room->name }}</h1>
        <p class="text-sm text-ink-muted">{{ $room->code }} · {{ $room->category?->name }} · {{ $room->activePairing?->device ? 'Perangkat: '.$room->activePairing->device->name : 'Belum ada perangkat terpasang' }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('manager.rooms.schedule', $room) }}" class="btn btn-secondary"><x-icon name="calendar" class="size-4" /> Jam & Pengecualian Jadwal</a>
        <a href="{{ route('manager.doors.index', ['ruang' => $room->id]) }}" class="btn btn-secondary"><x-icon name="wifi" class="size-4" /> Pantau Pintu</a>
    </div>
</div>

<section class="card mt-4 max-w-3xl p-5" aria-labelledby="door-status-title">
    <h2 id="door-status-title" class="section-title">Status Pintu</h2>
    <p class="mb-3 text-xs text-ink-muted">Status berdasarkan pembacaan sensor Hall dan diperbarui otomatis setiap 5 detik.</p>
    <x-live-door-status :url="route('rooms.door-status', $room)">
        <x-door-status-room :room="$room" />
    </x-live-door-status>
    <div class="mt-4 border-t border-line pt-4"><x-manual-door-control :room="$room" /></div>
</section>

<form method="POST" action="{{ route('manager.rooms.update', $room) }}" class="card mt-4 grid max-w-3xl gap-5 p-5">
    @csrf
    @method('PUT')
    @include('manager.rooms._form', ['room' => $room])
    <div class="flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan Perubahan</button>
        <a href="{{ route('manager.rooms.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>

@if ($room->status !== 'inactive')
    <section class="card mt-6 max-w-3xl border-red-200 p-5" aria-labelledby="archive-title">
        <h2 id="archive-title" class="section-title text-red-800">Arsipkan Ruangan</h2>
        <p class="mt-1 text-sm text-ink-muted">Ruangan yang diarsipkan tidak dapat dipesan lagi. Riwayat reservasi, laporan, dan log tetap disimpan.</p>
        @if ($affectedReservations->isNotEmpty())
            <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <p class="font-semibold">Terdapat {{ $affectedReservations->count() }} reservasi aktif/mendatang:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($affectedReservations as $res)
                        <li>{{ $res->reference }} · {{ $res->owner->name }} · {{ \App\Services\LocalTime::dateTime($res->starts_at) }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <form method="POST" action="{{ route('manager.rooms.archive', $room) }}" class="mt-4 flex flex-col gap-3" data-confirm="Arsipkan ruangan {{ $room->name }}? Ruangan tidak akan menerima reservasi baru.">
            @csrf
            @if ($affectedReservations->isNotEmpty())
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="konfirmasi_arsip" value="1" class="accent-red-700" required>
                    Saya telah meninjau reservasi terdampak dan tetap ingin mengarsipkan ruangan ini.
                </label>
            @endif
            <button type="submit" class="btn btn-danger w-fit">Arsipkan Ruang</button>
        </form>
    </section>
@else
    <form method="POST" action="{{ route('manager.rooms.destroy', $room) }}" class="mt-6" data-confirm="Hapus ruangan {{ $room->name }} ({{ $room->code }}) dari daftar? Riwayat tetap tersimpan. Tindakan ini tidak dapat dibatalkan.">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">Hapus Ruangan</button>
    </form>
@endif
@endsection
