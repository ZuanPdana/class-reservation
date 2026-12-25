@extends('layouts.admin')

@section('title', 'Log Penggunaan')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Log Penggunaan</h1>
<p class="text-sm text-ink-muted">Riwayat akses Enter, verifikasi kode, tindakan buka kunci manual, dan peristiwa sensor Hall pada ruang dalam cakupan Anda. Kode akses dan payload mentah keypad tidak pernah dicatat.</p>

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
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
        <label class="label" for="tanggal">Tanggal (WIB)</label>
        <input id="tanggal" type="date" name="tanggal" value="{{ $filters['tanggal'] }}" class="input">
    </div>
    <div>
        <label class="label" for="jenis">Jenis peristiwa</label>
        <select id="jenis" name="jenis" class="input">
            <option value="">Semua jenis</option>
            @foreach ($eventTypes as $val => $label)
                <option value="{{ $val }}" @selected($filters['jenis'] === $val)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="hasil">Hasil</label>
        <select id="hasil" name="hasil" class="input">
            <option value="">Semua hasil</option>
            @foreach ($outcomes as $val => $label)
                <option value="{{ $val }}" @selected($filters['hasil'] === $val)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="{{ route('manager.logs.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($logs->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Belum ada catatan penggunaan yang cocok dengan filter.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Log penggunaan ruang</caption>
                <thead>
                    <tr>
                        <th scope="col">Waktu (WIB)</th>
                        <th scope="col">Ruang</th>
                        <th scope="col">Jenis Peristiwa</th>
                        <th scope="col">Aktor / Perangkat</th>
                        <th scope="col">Keterangan</th>
                        <th scope="col">Hasil</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap tabular-nums">{{ LocalTime::dateTime($log->occurred_at) }}</td>
                            <td>{{ $log->room?->name ?? '—' }} <p class="text-xs text-ink-muted">{{ $log->room?->code }}</p></td>
                            <td>{{ $log->eventTypeLabel() }}</td>
                            <td>
                                {{ $log->actor?->name ?? ($log->event_type === 'enter_request' ? 'Pengguna keypad (anonim)' : 'Sistem / Sensor') }}
                                @if ($log->device)
                                    <p class="text-xs text-ink-muted">{{ $log->device->device_id }}</p>
                                @endif
                            </td>
                            <td>{{ $log->reason ?? '—' }}</td>
                            <td>
                                <span @class([
                                    'badge',
                                    'badge-brand' => in_array($log->decision, ['allowed', 'granted', 'published', 'executed', 'accepted', 'resolved', 'closed'], true),
                                    'badge-danger' => in_array($log->decision, ['denied', 'rejected', 'failed', 'invalidated', 'open'], true),
                                    'badge-neutral' => ! in_array($log->decision, ['allowed', 'granted', 'published', 'executed', 'accepted', 'resolved', 'closed', 'denied', 'rejected', 'failed', 'invalidated', 'open'], true),
                                ])>{{ $log->decisionLabel() }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$logs" class="mt-4" />
@endsection
