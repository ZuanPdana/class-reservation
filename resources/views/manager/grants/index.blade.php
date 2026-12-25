@extends('layouts.admin')

@section('title', 'Hak Akses Penyewa')

@section('content')
<h1 class="page-title">Hak Akses Penyewa</h1>
<p class="text-sm text-ink-muted">Kelola kategori ruangan yang dapat dipesan setiap Penyewa dalam cakupan Anda. Hak akses kategori milik pengelola lain tidak akan berubah.</p>

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
    <div class="min-w-52 flex-1">
        <label class="label" for="q">Cari nama atau email Penyewa</label>
        <input id="q" type="search" name="q" value="{{ $search }}" class="input">
    </div>
    <div>
        <label class="label" for="kategori">Kategori</label>
        <select id="kategori" name="kategori" class="input">
            <option value="">Semua kategori</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="{{ route('manager.grants.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($tenants->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Tidak ada akun Penyewa aktif yang cocok.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar hak akses penyewa</caption>
                <thead>
                    <tr>
                        <th scope="col">Penyewa</th>
                        <th scope="col">Kategori Diberikan (Cakupan Anda)</th>
                        <th scope="col"><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tenants as $tenant)
                        <tr>
                            <td>
                                <p class="font-semibold">{{ $tenant->name }}</p>
                                <p class="text-xs text-ink-muted">{{ $tenant->email }}</p>
                            </td>
                            <td>
                                @if ($tenant->categories->isEmpty())
                                    <span class="text-xs text-ink-muted">Belum memiliki akses</span>
                                @else
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($tenant->categories as $category)
                                            <span class="badge badge-brand">{{ $category->name }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="text-right">
                                <a href="{{ route('manager.grants.edit', $tenant) }}" class="btn btn-secondary btn-sm">Atur Akses</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$tenants" class="mt-4" />
@endsection
