@extends('layouts.admin')

@section('title', 'Buat Reservasi')

@section('content')
<h1 class="page-title">Buat Reservasi</h1>
<div class="mt-3"><x-booking-steps :current="1" /></div>

@if ($room)
    <p class="mt-4 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        Slot dipilih dari jadwal: <span class="font-semibold">{{ $room->name }}</span>
        @if (! empty($prefill['tanggal'])) · {{ $prefill['tanggal'] }} @endif
        @if (! empty($prefill['mulai'])) · mulai {{ str_replace(':', '.', $prefill['mulai']) }} WIB @endif
    </p>
@endif

<div class="card mt-4 max-w-3xl">
    <form method="GET" class="flex flex-wrap items-end gap-2 border-b border-line p-4" role="search">
        @foreach (array_filter($prefill) as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <div class="min-w-48 flex-1">
            <label for="q" class="label">Cari Penyewa aktif</label>
            <input id="q" type="search" name="q" value="{{ $search }}" placeholder="Nama atau email" class="input">
        </div>
        <button type="submit" class="btn btn-secondary"><x-icon name="search" class="size-4" /> Cari</button>
    </form>

    @forelse ($tenants as $tenant)
        <a href="{{ route('admin.reservations.slot', [...array_filter($prefill), 'penyewa' => $tenant->id]) }}" class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3 last:border-0 hover:bg-canvas">
            <span>
                <span class="block font-semibold">{{ $tenant->name }}</span>
                <span class="block text-sm text-ink-muted">{{ $tenant->email }}</span>
                <span class="block text-xs text-ink-muted">Kategori: {{ $tenant->categories->pluck('name')->join(', ') ?: 'belum ada izin dari Pengelola' }}</span>
            </span>
            <span class="flex items-center gap-2">
                @if ($room)
                    @if ($tenant->categories->contains('id', $room->category_id))
                        <span class="badge badge-brand"><x-icon name="check" class="size-3.5" />Berhak atas ruang ini</span>
                    @else
                        <span class="badge badge-warning"><x-icon name="ban" class="size-3.5" />Tanpa izin ruang ini</span>
                    @endif
                @endif
                <span class="btn btn-secondary btn-sm">Pilih <x-icon name="arrow-right" class="size-4" /></span>
            </span>
        </a>
    @empty
        <p class="p-6 text-sm text-ink-muted">
            {{ $search !== '' ? 'Tidak ada Penyewa aktif yang cocok.' : 'Belum ada Penyewa aktif.' }}
            <a href="{{ route('admin.users.create') }}" class="font-semibold text-brand underline">Tambah Pengguna</a>
        </p>
    @endforelse
</div>
<div class="max-w-3xl"><x-pagination :paginator="$tenants" class="mt-4" /></div>
@endsection
