@extends('layouts.admin')

@section('title', 'Kategori Ruang')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="page-title">Kategori Ruang</h1>
        <p class="text-sm text-ink-muted">Kategori mengelompokkan ruangan dan menjadi dasar pemberian hak akses bagi Penyewa.</p>
    </div>
    <a href="{{ route('manager.categories.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Kategori</a>
</div>

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
    <div class="min-w-52 flex-1">
        <label class="label" for="q">Cari nama atau deskripsi</label>
        <input id="q" type="search" name="q" value="{{ $search }}" class="input">
    </div>
    <div>
        <label class="label" for="status">Status</label>
        <select id="status" name="status" class="input">
            <option value="">Semua status</option>
            <option value="aktif" @selected($status === 'aktif')>Aktif</option>
            <option value="arsip" @selected($status === 'arsip')>Diarsipkan</option>
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="{{ route('manager.categories.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($categories->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Belum ada kategori ruang dalam cakupan Anda.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar kategori ruang</caption>
                <thead>
                    <tr>
                        <th scope="col">Kategori</th>
                        <th scope="col">Ruang</th>
                        <th scope="col">Penyewa Aktif</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr>
                            <td>
                                <a href="{{ route('manager.categories.edit', $category) }}" class="font-semibold text-brand hover:underline">{{ $category->name }}</a>
                                @if ($category->description)
                                    <p class="text-xs text-ink-muted">{{ \Illuminate\Support\Str::limit($category->description, 90) }}</p>
                                @endif
                            </td>
                            <td class="tabular-nums">{{ $category->rooms_count }}</td>
                            <td class="tabular-nums">{{ $category->active_users_count }}</td>
                            <td>
                                <span @class(['badge', 'badge-brand' => $category->is_active, 'badge-neutral' => ! $category->is_active])>
                                    {{ $category->is_active ? 'Aktif' : 'Diarsipkan' }}
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('manager.categories.edit', $category) }}" class="btn btn-secondary btn-sm">Ubah</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$categories" class="mt-4" />
@endsection
