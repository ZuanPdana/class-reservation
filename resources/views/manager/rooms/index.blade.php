@extends('layouts.admin')

@section('title', 'Ruang')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="page-title">Ruang</h1>
        <p class="text-sm text-ink-muted">Kelola ruangan, jam operasional, dan pengaturan akses dalam cakupan Anda.</p>
    </div>
    <a href="{{ route('manager.rooms.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Ruang</a>
</div>

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
    <div class="min-w-52 flex-1">
        <label class="label" for="q">Cari kode, nama, atau gedung</label>
        <input id="q" type="search" name="q" value="{{ $search }}" class="input" placeholder="Misal: KLS-101 atau Gedung Utama">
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
    <div>
        <label class="label" for="status">Status</label>
        <select id="status" name="status" class="input">
            <option value="">Semua status</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="{{ route('manager.rooms.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($rooms->isEmpty())
        <div class="p-6 text-center text-sm text-ink-muted">
            <p>Belum ada ruangan dalam cakupan yang cocok dengan filter.</p>
            <a href="{{ route('manager.rooms.create') }}" class="btn btn-secondary mt-3">Tambah Ruang Pertama</a>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar ruang dikelola</caption>
                <thead>
                    <tr>
                        <th scope="col">Kode & Nama</th>
                        <th scope="col">Kategori</th>
                        <th scope="col">Lokasi</th>
                        <th scope="col">Mode Akses</th>
                        <th scope="col">Perangkat</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rooms as $room)
                        @php $device = $room->activePairing?->device; @endphp
                        <tr>
                            <td>
                                <a href="{{ route('manager.rooms.edit', $room) }}" class="font-semibold text-brand hover:underline">{{ $room->name }}</a>
                                <p class="text-xs text-ink-muted">{{ $room->code }}@if ($room->capacity) · Kapasitas {{ $room->capacity }} @endif</p>
                            </td>
                            <td>{{ $room->category?->name ?? '—' }}</td>
                            <td>
                                {{ $room->building ?: $room->location ?: '—' }}
                                @if ($room->floor || $room->room_number)
                                    <p class="text-xs text-ink-muted">{{ implode(' · ', array_filter([$room->floor, $room->room_number ? 'No. '.$room->room_number : null])) }}</p>
                                @endif
                            </td>
                            <td><span class="badge badge-neutral">{{ $room->access_mode === 'code' ? 'Kode TOTP' : 'Enter' }}</span></td>
                            <td>
                                @if ($device)
                                    <span @class(['badge', 'badge-brand' => $device->isConnected(), 'badge-danger' => ! $device->isConnected() && $device->is_active, 'badge-neutral' => ! $device->is_active])>
                                        <x-icon :name="$device->isConnected() ? 'wifi' : 'wifi-off'" class="size-3.5" />{{ $device->connectivityLabel() }}
                                    </span>
                                    <p class="text-xs text-ink-muted">{{ $device->device_id }}</p>
                                @else
                                    <span class="text-xs text-ink-muted">Belum dipasangkan</span>
                                @endif
                            </td>
                            <td>
                                <span @class(['badge', 'badge-brand' => $room->status === 'active', 'badge-warning' => $room->status === 'maintenance', 'badge-neutral' => $room->status === 'inactive'])>
                                    {{ $statuses[$room->status] ?? $room->status }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap text-right">
                                <div class="mb-3 text-left whitespace-normal"><x-manual-door-control :room="$room" /></div>
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ route('manager.rooms.schedule', $room) }}" class="btn btn-secondary btn-sm">Jadwal</a>
                                    <a href="{{ route('manager.rooms.edit', $room) }}" class="btn btn-secondary btn-sm">Ubah</a>
                                    <form method="POST" action="{{ route('manager.rooms.destroy', $room) }}" data-confirm="Hapus ruangan {{ $room->name }} ({{ $room->code }}) dari daftar? Riwayat tetap tersimpan. Tindakan ini tidak dapat dibatalkan.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm" aria-label="Hapus ruangan {{ $room->name }}">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$rooms" class="mt-4" />
@endsection
