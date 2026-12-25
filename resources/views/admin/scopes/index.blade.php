@extends('layouts.admin')

@section('title', 'Cakupan Pengelola')

@section('content')
<h1 class="page-title">Cakupan Pengelola</h1>
<p class="text-sm text-ink-muted">Atur ruangan dan kategori yang dikelola setiap Pengelola. Izin kategori untuk Penyewa tetap diberikan oleh Pengelola.</p>

@if ($orphanedRooms->isNotEmpty())
    <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
        <p class="font-semibold">{{ $orphanedRooms->count() }} ruangan belum memiliki Pengelola aktif:</p>
        <p>{{ $orphanedRooms->map(fn ($room) => $room->name.' ('.$room->code.')')->join(', ') }}</p>
    </div>
@endif

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
    <div class="min-w-52 flex-1">
        <label class="label" for="q">Cari Pengelola, ruangan, atau kategori</label>
        <input id="q" type="search" name="q" value="{{ $search }}" class="input">
    </div>
    <button type="submit" class="btn btn-primary">Cari</button>
    <a href="{{ route('admin.scopes.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($managers->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Tidak ada Pengelola yang cocok. <a href="{{ route('admin.users.create') }}" class="font-semibold text-brand underline">Tambah Pengguna</a></p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th scope="col">Pengelola</th><th scope="col">Ruangan</th><th scope="col">Kategori</th><th scope="col"><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @foreach ($managers as $manager)
                        <tr>
                            <td>
                                <p class="font-semibold">{{ $manager->name }}</p>
                                <p class="text-ink-muted">{{ $manager->email }}</p>
                                @unless ($manager->is_active)<span class="badge badge-neutral">Nonaktif</span>@endunless
                            </td>
                            <td>{{ $manager->managedRooms->pluck('name')->join(', ') ?: '—' }}</td>
                            <td>{{ $manager->managedCategories->pluck('name')->join(', ') ?: '—' }}</td>
                            <td class="text-right"><a href="{{ route('admin.scopes.edit', $manager) }}" class="btn btn-secondary btn-sm">Atur<span class="sr-only"> cakupan {{ $manager->name }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$managers" class="mt-4" />
@endsection
