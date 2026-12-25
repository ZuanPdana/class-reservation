@extends('layouts.admin')

@section('title', 'Konfirmasi Reservasi')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Buat Reservasi</h1>
<div class="mt-3"><x-booking-steps :current="3" /></div>

<div class="card mt-4 max-w-2xl p-5">
    <h2 class="section-title">Ringkasan reservasi</h2>
    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-[9rem_1fr]">
        <dt class="text-ink-muted">Penyewa</dt>
        <dd class="font-semibold">{{ $tenant->name }} <span class="font-normal text-ink-muted">· {{ $tenant->email }}</span></dd>
        <dt class="text-ink-muted">Ruangan</dt>
        <dd>{{ $room->name }} <span class="text-ink-muted">· {{ $room->building ?: $room->location }}</span></dd>
        <dt class="text-ink-muted">Jadwal</dt>
        <dd class="tabular-nums">{{ LocalTime::date($startsAt) }} · {{ LocalTime::range($startsAt, $endsAt) }} ({{ $duration }} menit)</dd>
        <dt class="text-ink-muted">Dicatat sebagai</dt>
        <dd>Dibuat oleh {{ auth()->user()->name }} atas nama {{ $tenant->name }}</dd>
    </dl>
    <p class="mt-4 text-sm text-ink-muted">Penyewa menerima konfirmasi melalui notifikasi akun dan surel. Kode akses hanya terlihat oleh Penyewa.</p>

    <form method="POST" action="{{ route('admin.reservations.store') }}" class="mt-5 flex flex-wrap gap-2">
        @csrf
        <input type="hidden" name="penyewa" value="{{ $tenant->id }}">
        <input type="hidden" name="ruang" value="{{ $room->id }}">
        <input type="hidden" name="tanggal" value="{{ $date->toDateString() }}">
        <input type="hidden" name="mulai" value="{{ $start }}">
        <input type="hidden" name="durasi" value="{{ $duration }}">
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Konfirmasi Reservasi</button>
        <a href="{{ route('admin.reservations.slot', ['penyewa' => $tenant->id, 'ruang' => $room->id, 'tanggal' => $date->toDateString(), 'durasi' => $duration, 'mulai' => $start]) }}" class="btn btn-secondary">Ubah jadwal</a>
    </form>
</div>
@endsection
