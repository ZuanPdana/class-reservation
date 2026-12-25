@extends('layouts.admin')

@section('title', 'Tambah Ruang')

@section('content')
<a href="{{ route('manager.rooms.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke daftar ruang</a>
<h1 class="page-title mt-2">Tambah Ruang</h1>
<p class="text-sm text-ink-muted">Ruangan baru otomatis berada dalam cakupan Anda dan dapat digunakan sebelum perangkat IoT dipasangkan.</p>

@if ($categories->isEmpty())
    <div class="card mt-4 max-w-2xl p-5 text-sm">
        <p class="font-semibold">Belum ada kategori ruang aktif dalam cakupan Anda.</p>
        <p class="mt-1 text-ink-muted">Tambahkan kategori ruang terlebih dahulu sebelum membuat ruangan.</p>
        <a href="{{ route('manager.categories.create') }}" class="btn btn-primary mt-3">Tambah Kategori Ruang</a>
    </div>
@else
    <form method="POST" action="{{ route('manager.rooms.store') }}" class="card mt-4 grid max-w-3xl gap-5 p-5">
        @csrf
        @include('manager.rooms._form', ['room' => null])
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan Ruang</button>
            <a href="{{ route('manager.rooms.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
@endif
@endsection
