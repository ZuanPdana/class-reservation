@extends('layouts.admin')

@section('title', 'Reservasi')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Reservasi</h1>
<p class="text-sm text-ink-muted">Daftar reservasi untuk ruangan yang berada dalam cakupan Anda.</p>

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
    <div class="min-w-48 flex-1">
        <label class="label" for="q">Cari referensi atau penyewa</label>
        <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="input">
    </div>
    <div>
        <label class="label" for="ruang">Ruang</label>
        <select id="ruang" name="ruang" class="input">
            <option value="">Semua ruang</option>
            @foreach ($rooms as $room)
                <option value="{{ $room->id }}" @selected($filters['ruang'] === $room->id)>{{ $room->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="kategori">Kategori</label>
        <select id="kategori" name="kategori" class="input">
            <option value="">Semua kategori</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected($filters['kategori'] === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="status">Status</label>
        <select id="status" name="status" class="input">
            <option value="">Semua status</option>
            @foreach ($statusFilters as $val => $label)
                <option value="{{ $val }}" @selected($filters['status'] === $val)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="{{ route('manager.reservations.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($reservations->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Tidak ada reservasi yang cocok dengan filter.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar reservasi ruang dikelola</caption>
                <thead>
                    <tr>
                        <th scope="col">Referensi</th>
                        <th scope="col">Ruang</th>
                        <th scope="col">Penyewa</th>
                        <th scope="col">Jadwal (WIB)</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reservations as $reservation)
                        <tr>
                            <td><a href="{{ route('manager.reservations.show', $reservation) }}" class="font-semibold text-brand hover:underline">{{ $reservation->reference }}</a></td>
                            <td>{{ $reservation->room->name }} <p class="text-xs text-ink-muted">{{ $reservation->room->code }}</p></td>
                            <td>{{ $reservation->owner->name }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ LocalTime::shortDate($reservation->starts_at) }}<p class="text-xs text-ink-muted">{{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</p></td>
                            <td><x-state-badge :state="$reservation->stateLabel()" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$reservations" class="mt-4" />
@endsection
