@extends('layouts.admin')

@section('title', 'Atur Hak Akses '.$tenant->name)

@section('content')
<a href="{{ route('manager.grants.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke hak akses penyewa</a>
<h1 class="page-title mt-2">Hak Akses {{ $tenant->name }}</h1>
<p class="text-sm text-ink-muted">{{ $tenant->email }} · Hanya kategori dalam cakupan Anda yang ditampilkan dan dapat diubah.</p>

@if ($categories->isEmpty())
    <div class="card mt-4 max-w-2xl p-5 text-sm text-ink-muted">Belum ada kategori aktif dalam cakupan Anda.</div>
@else
    <form method="POST" action="{{ route('manager.grants.review', $tenant) }}" class="mt-4 max-w-2xl">
        @csrf
        <fieldset class="card p-4">
            <legend class="section-title float-left mb-2 w-full">Kategori Ruang</legend>
            <label class="sr-only" for="filter-categories">Cari kategori</label>
            <input id="filter-categories" type="search" class="input" placeholder="Cari kategori" data-filter-input="grant-category-list">
            <ul id="grant-category-list" class="mt-2 max-h-96 overflow-y-auto">
                @foreach ($categories as $category)
                    <li data-filter-text="{{ $category->name }} {{ $category->description }}">
                        <label class="flex items-start gap-2.5 rounded-lg px-2 py-2 text-sm hover:bg-canvas">
                            <input type="checkbox" name="categories[]" value="{{ $category->id }}" class="mt-0.5 accent-brand" @checked(in_array($category->id, $selectedIds))>
                            <span>
                                <span class="font-medium">{{ $category->name }}</span>
                                @if ($category->description)
                                    <span class="block text-xs text-ink-muted">{{ $category->description }}</span>
                                @endif
                            </span>
                        </label>
                    </li>
                @endforeach
                <li data-filter-empty hidden class="px-2 py-2 text-sm text-ink-muted">Tidak ada kategori yang cocok.</li>
            </ul>
        </fieldset>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">Tinjau Perubahan</button>
            <a href="{{ route('manager.grants.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
@endif
@endsection
