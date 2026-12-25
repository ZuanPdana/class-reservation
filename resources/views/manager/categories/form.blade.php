@extends('layouts.admin')

@section('title', $category->exists ? 'Ubah Kategori' : 'Tambah Kategori')

@section('content')
<a href="{{ route('manager.categories.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke kategori ruang</a>
<h1 class="page-title mt-2">{{ $category->exists ? 'Ubah '.$category->name : 'Tambah Kategori Ruang' }}</h1>

<form method="POST" action="{{ $category->exists ? route('manager.categories.update', $category) : route('manager.categories.store') }}" class="card mt-4 grid max-w-2xl gap-4 p-5">
    @csrf
    @if ($category->exists) @method('PUT') @endif
    <div>
        <label for="name" class="label">Nama kategori</label>
        <input id="name" name="name" type="text" maxlength="100" value="{{ old('name', $category->name) }}" required class="input" placeholder="Misal: Ruang Kelas Semester 1">
        @error('name')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="description" class="label">Deskripsi (opsional)</label>
        <textarea id="description" name="description" rows="3" maxlength="1000" class="input">{{ old('description', $category->description) }}</textarea>
    </div>
    @if ($category->exists)
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_active" value="1" class="accent-brand" @checked(old('is_active', $category->is_active))>
            Kategori aktif (dapat digunakan untuk pemesanan dan pemberian hak akses)
        </label>
    @endif
    <div class="flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan</button>
        <a href="{{ route('manager.categories.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>

@if ($category->exists && $category->is_active)
    <section class="card mt-6 max-w-2xl border-red-200 p-5">
        <h2 class="section-title text-red-800">Arsipkan Kategori</h2>
        <p class="mt-1 text-sm text-ink-muted">Mengarsipkan kategori menonaktifkan pemesanan baru untuk {{ $category->rooms_count }} ruangan di dalamnya, namun menjaga seluruh riwayat.</p>
        <form method="POST" action="{{ route('manager.categories.archive', $category) }}" class="mt-3" data-confirm="Arsipkan kategori {{ $category->name }}?">
            @csrf
            <button type="submit" class="btn btn-danger">Arsipkan Kategori</button>
        </form>
    </section>
@endif
@endsection
