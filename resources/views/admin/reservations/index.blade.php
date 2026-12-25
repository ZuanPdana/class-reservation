@extends('layouts.admin')

@section('title', 'Reservasi')

@section('content')
@use('App\Services\LocalTime')
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="page-title">Reservasi</h1>
        @if ($filters['waktu'] === 'hari-ini')
            <p class="text-sm text-ink-muted">Reservasi dikonfirmasi atau selesai yang berlangsung pada {{ LocalTime::date(now()) }}.</p>
        @elseif ($filters['waktu'] === 'berlangsung')
            <p class="text-sm text-ink-muted">Reservasi yang sedang berlangsung saat ini.</p>
        @elseif ($filters['mulai_tanggal'])
            <p class="text-sm text-ink-muted">Reservasi (tanpa pembatalan) yang mulai pada {{ LocalTime::date(LocalTime::parseDate($filters['mulai_tanggal'])) }}.</p>
        @endif
    </div>
    <a href="{{ route('admin.reservations.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Reservasi</a>
</div>

<form method="GET" class="card mt-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Filter reservasi">
    @if ($filters['waktu'])
        <input type="hidden" name="waktu" value="{{ $filters['waktu'] }}">
    @endif
    @if ($filters['mulai_tanggal'])
        <input type="hidden" name="mulai_tanggal" value="{{ $filters['mulai_tanggal'] }}">
    @endif
    <div>
        <label class="label" for="dari">Dari tanggal</label>
        <input id="dari" type="date" name="dari" value="{{ $filters['dari'] }}" class="input">
    </div>
    <div>
        <label class="label" for="sampai">Sampai tanggal</label>
        <input id="sampai" type="date" name="sampai" value="{{ $filters['sampai'] }}" class="input">
    </div>
    <div>
        <label class="label" for="ruang">Ruangan</label>
        <select id="ruang" name="ruang" class="input">
            <option value="">Semua ruangan</option>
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
        <label class="label" for="penyewa">Penyewa</label>
        <select id="penyewa" name="penyewa" class="input">
            <option value="">Semua Penyewa</option>
            @foreach ($tenants as $tenant)
                <option value="{{ $tenant->id }}" @selected($filters['penyewa'] === $tenant->id)>{{ $tenant->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="pembuat">Dibuat oleh</label>
        <select id="pembuat" name="pembuat" class="input">
            <option value="">Siapa saja</option>
            <option value="mandiri" @selected($filters['pembuat'] === 'mandiri')>Penyewa sendiri</option>
            @foreach ($creators as $creator)
                <option value="{{ $creator->id }}" @selected($filters['pembuat'] === (string) $creator->id)>{{ $creator->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="status">Status</label>
        <select id="status" name="status" class="input">
            <option value="">Semua status</option>
            @foreach ($statusFilters as $value => $label)
                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex items-end gap-2">
        <button type="submit" class="btn btn-primary">Terapkan</button>
        <a href="{{ route('admin.reservations.index') }}" class="btn btn-secondary">Atur Ulang</a>
    </div>
</form>

<div class="card mt-4">
    @if ($reservations->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Tidak ada reservasi yang cocok dengan filter ini.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar reservasi</caption>
                <thead>
                    <tr>
                        <th scope="col">Referensi</th>
                        <th scope="col">Jadwal (WIB)</th>
                        <th scope="col">Ruangan</th>
                        <th scope="col">Penyewa</th>
                        <th scope="col">Dibuat oleh</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reservations as $reservation)
                        <tr>
                            <td><a class="font-semibold text-brand hover:underline" href="{{ route('admin.reservations.show', [$reservation, 'kembali' => request()->getRequestUri()]) }}">{{ $reservation->reference }}</a></td>
                            <td class="whitespace-nowrap tabular-nums">{{ LocalTime::shortDate($reservation->starts_at) }}<br><span class="text-ink-muted">{{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</span></td>
                            <td>{{ $reservation->room->name }}</td>
                            <td>{{ $reservation->owner->name }}</td>
                            <td>{{ $reservation->initiator?->name ?? 'Penyewa sendiri' }}</td>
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
