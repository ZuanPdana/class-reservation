@extends('layouts.admin')

@section('title', 'Reservasi Saya')

@section('content')
@use('App\Services\LocalTime')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="page-title">Reservasi Saya</h1>
        <p class="text-sm text-ink-muted">Termasuk reservasi yang dibuat oleh Anda maupun yang dibantu oleh Admin.</p>
    </div>
    <a href="{{ route('rooms.index') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Cari Ruang</a>
</div>

<nav aria-label="Filter status reservasi" class="mt-4 flex flex-wrap gap-1.5">
    @foreach ($tabs as $key => $label)
        <a href="{{ route('reservations.index', $key === 'semua' ? [] : ['status' => $key]) }}"
            @class(['btn btn-sm', 'btn-primary' => $tab === $key, 'btn-secondary' => $tab !== $key])
            @if ($tab === $key) aria-current="page" @endif>
            {{ $label }}
        </a>
    @endforeach
</nav>

<div class="card mt-4">
    @if ($reservations->isEmpty())
        <div class="p-8 text-center text-sm text-ink-muted">
            <p>Belum ada reservasi pada kategori ini.</p>
            <a href="{{ route('rooms.index') }}" class="btn btn-secondary mt-3">Cari Ruang</a>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar reservasi saya</caption>
                <thead>
                    <tr>
                        <th scope="col">Referensi</th>
                        <th scope="col">Ruang</th>
                        <th scope="col">Jadwal (WIB)</th>
                        <th scope="col">Mode Akses</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Detail</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reservations as $reservation)
                        <tr>
                            <td>
                                <a href="{{ route('reservations.show', $reservation) }}" class="font-semibold text-brand hover:underline">{{ $reservation->reference }}</a>
                                @if ($reservation->initiator)
                                    <p class="text-xs text-ink-muted">Dibantu {{ $reservation->initiator->name }}</p>
                                @endif
                            </td>
                            <td>
                                {{ $reservation->room->name }}
                                <p class="text-xs text-ink-muted">{{ $reservation->room->code }} · {{ $reservation->room->category?->name }}</p>
                            </td>
                            <td class="whitespace-nowrap tabular-nums">
                                {{ LocalTime::shortDate($reservation->starts_at) }}
                                <p class="text-xs text-ink-muted">{{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</p>
                            </td>
                            <td><span class="badge badge-neutral">{{ $reservation->access_mode === 'code' ? 'Kode TOTP' : 'Enter' }}</span></td>
                            <td><x-state-badge :state="$reservation->stateLabel()" /></td>
                            <td class="text-right">
                                <a href="{{ route('reservations.show', $reservation) }}" class="btn btn-secondary btn-sm">Lihat</a>
                                @if ($reservation->status === 'confirmed' && $reservation->ends_at->isFuture())
                                    @php $upcoming = $reservation->starts_at->isFuture(); @endphp
                                    <form class="inline-block" method="POST" action="{{ route($upcoming ? 'reservations.cancel' : 'reservations.finish', $reservation) }}"
                                          data-confirm="{{ $upcoming ? 'Batalkan reservasi' : 'Akhiri reservasi' }} {{ $reservation->reference }} di {{ $reservation->room->name }}? Akses pintu akan dinonaktifkan dan slot dilepas.">
                                        @csrf
                                        <button type="submit" class="btn btn-danger btn-sm">{{ $upcoming ? 'Batalkan' : 'Akhiri' }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$reservations" class="mt-4" />
@endsection
