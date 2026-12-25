@extends('layouts.admin')

@section('title', 'Tinjau cakupan '.$manager->name)

@section('content')
@php
    $hasChanges = $addedRooms->isNotEmpty() || $removedRooms->isNotEmpty() || $addedCategories->isNotEmpty() || $removedCategories->isNotEmpty();
@endphp
<h1 class="page-title">Tinjau perubahan cakupan</h1>
<p class="text-sm text-ink-muted">{{ $manager->name }} · {{ $manager->email }}</p>

<div class="card mt-4 max-w-3xl p-5">
    @if (! $hasChanges)
        <p class="text-sm">Tidak ada perubahan.</p>
    @else
        <dl class="grid gap-4 sm:grid-cols-2">
            @foreach ([
                'Ruangan ditambahkan' => [$addedRooms, 'plus', 'text-brand-strong'],
                'Ruangan dihapus' => [$removedRooms, 'x', 'text-red-700'],
                'Kategori ditambahkan' => [$addedCategories, 'plus', 'text-brand-strong'],
                'Kategori dihapus' => [$removedCategories, 'x', 'text-red-700'],
            ] as $label => [$items, $icon, $tone])
                <div>
                    <dt class="text-sm font-semibold">{{ $label }}</dt>
                    @forelse ($items as $item)
                        <dd class="mt-1 flex items-center gap-1.5 text-sm {{ $tone }}"><x-icon :name="$icon" class="size-3.5" />{{ $item->name }}</dd>
                    @empty
                        <dd class="mt-1 text-sm text-ink-muted">Tidak ada</dd>
                    @endforelse
                </div>
            @endforeach
        </dl>
    @endif

    @if ($orphanedRooms->isNotEmpty())
        <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">
            <p class="font-semibold">Peringatan: ruangan berikut akan tanpa Pengelola aktif.</p>
            <p>{{ $orphanedRooms->pluck('name')->join(', ') }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.scopes.update', $manager) }}" class="mt-5 flex flex-wrap gap-2">
        @csrf
        @method('PUT')
        @foreach ($roomIds as $id)<input type="hidden" name="rooms[]" value="{{ $id }}">@endforeach
        @foreach ($categoryIds as $id)<input type="hidden" name="categories[]" value="{{ $id }}">@endforeach
        @if ($hasChanges)
            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        @endif
        <a href="{{ route('admin.scopes.edit', $manager) }}" class="btn btn-secondary">Kembali mengubah</a>
    </form>
</div>
@endsection
