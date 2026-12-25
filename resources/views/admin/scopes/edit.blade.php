@extends('layouts.admin')

@section('title', 'Atur cakupan '.$manager->name)

@section('content')
<a href="{{ route('admin.scopes.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke cakupan</a>
<h1 class="page-title mt-2">Cakupan {{ $manager->name }}</h1>
@unless ($manager->is_active)
    <p class="mt-1 text-sm text-amber-800">Akun ini nonaktif, sehingga tidak dihitung sebagai Pengelola aktif.</p>
@endunless

<form method="POST" action="{{ route('admin.scopes.review', $manager) }}" class="mt-4">
    @csrf
    <div class="grid gap-6 lg:grid-cols-2">
        <fieldset class="card p-4">
            <legend class="section-title float-left mb-2 w-full">Ruangan</legend>
            <label class="sr-only" for="filter-rooms">Cari ruangan</label>
            <input id="filter-rooms" type="search" class="input" placeholder="Cari ruangan" data-filter-input="room-list">
            <ul id="room-list" class="mt-2 max-h-80 overflow-y-auto">
                @foreach ($rooms as $room)
                    <li data-filter-text="{{ $room->name }} {{ $room->code }} {{ $room->category->name }} {{ $room->building }}">
                        <label class="flex items-start gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-canvas">
                            <input type="checkbox" name="rooms[]" value="{{ $room->id }}" class="mt-0.5 accent-brand" @checked(in_array($room->id, $selectedRooms))>
                            <span><span class="font-medium">{{ $room->name }}</span> <span class="text-ink-muted">· {{ $room->code }} · {{ $room->category->name }}</span></span>
                        </label>
                    </li>
                @endforeach
                <li data-filter-empty hidden class="px-2 py-1.5 text-sm text-ink-muted">Tidak ada ruangan yang cocok.</li>
            </ul>
        </fieldset>
        <fieldset class="card p-4">
            <legend class="section-title float-left mb-2 w-full">Kategori</legend>
            <label class="sr-only" for="filter-categories">Cari kategori</label>
            <input id="filter-categories" type="search" class="input" placeholder="Cari kategori" data-filter-input="category-list">
            <ul id="category-list" class="mt-2 max-h-80 overflow-y-auto">
                @foreach ($categories as $category)
                    <li data-filter-text="{{ $category->name }}">
                        <label class="flex items-start gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-canvas">
                            <input type="checkbox" name="categories[]" value="{{ $category->id }}" class="mt-0.5 accent-brand" @checked(in_array($category->id, $selectedCategories))>
                            <span class="font-medium">{{ $category->name }}</span>
                        </label>
                    </li>
                @endforeach
                <li data-filter-empty hidden class="px-2 py-1.5 text-sm text-ink-muted">Tidak ada kategori yang cocok.</li>
            </ul>
        </fieldset>
    </div>
    <div class="mt-4 flex gap-2">
        <button type="submit" class="btn btn-primary">Tinjau Perubahan</button>
        <a href="{{ route('admin.scopes.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>
@endsection
