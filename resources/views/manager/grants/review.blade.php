@extends('layouts.admin')

@section('title', 'Tinjau Perubahan Hak Akses')

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('manager.grants.edit', $tenant) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ubah pilihan</a>
<h1 class="page-title mt-2">Tinjau Hak Akses {{ $tenant->name }}</h1>

<div class="mt-4 grid max-w-3xl gap-4">
    <div class="card p-5">
        <h2 class="section-title">Ringkasan Perubahan</h2>
        @if ($added->isEmpty() && $removed->isEmpty())
            <p class="mt-2 text-sm text-ink-muted">Tidak ada perubahan hak akses kategori.</p>
        @else
            <div class="mt-3 grid gap-4 sm:grid-cols-2 text-sm">
                <div>
                    <p class="font-semibold text-brand-strong">Ditambahkan ({{ $added->count() }})</p>
                    <ul class="mt-1 list-disc pl-5">
                        @forelse ($added as $cat)
                            <li>{{ $cat->name }}</li>
                        @empty
                            <li class="text-ink-muted">Tidak ada</li>
                        @endforelse
                    </ul>
                </div>
                <div>
                    <p class="font-semibold text-red-700">Dicabut ({{ $removed->count() }})</p>
                    <ul class="mt-1 list-disc pl-5">
                        @forelse ($removed as $cat)
                            <li>{{ $cat->name }}</li>
                        @empty
                            <li class="text-ink-muted">Tidak ada</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @endif
    </div>

    @if ($affectedReservations->isNotEmpty())
        <div class="card border-amber-300 bg-amber-50/50 p-5 text-sm">
            <h2 class="section-title text-amber-900">Reservasi Terdampak ({{ $affectedReservations->count() }})</h2>
            <p class="mt-1 text-amber-900">Pencabutan hak akses langsung menghentikan akses Enter dan kode pada reservasi di bawah ini, namun riwayat reservasi tetap dipertahankan untuk Anda tinjau.</p>
            <ul class="mt-3 divide-y divide-amber-200">
                @foreach ($affectedReservations as $res)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><strong>{{ $res->reference }}</strong> · {{ $res->room->name }} · {{ LocalTime::dateTime($res->starts_at) }}</span>
                        <a href="{{ route('manager.reservations.show', $res) }}" class="font-semibold text-brand hover:underline">Tinjau</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('manager.grants.update', $tenant) }}" class="flex flex-wrap gap-2">
        @csrf
        @method('PUT')
        @foreach ($selectedIds as $id)
            <input type="hidden" name="categories[]" value="{{ $id }}">
        @endforeach
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan Perubahan</button>
        <a href="{{ route('manager.grants.index') }}" class="btn btn-secondary">Batal</a>
    </form>
</div>
@endsection
