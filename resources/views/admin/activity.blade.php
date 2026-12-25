@extends('layouts.admin')

@section('title', 'Log Aktivitas')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Log Aktivitas</h1>
<p class="text-sm text-ink-muted">Riwayat tindakan Admin. Kata sandi, kode, dan rahasia tidak pernah dicatat.</p>

<form method="GET" class="card mt-4 grid gap-3 p-4 sm:grid-cols-3 lg:grid-cols-6">
    <div>
        <label class="label" for="dari">Dari tanggal</label>
        <input id="dari" type="date" name="dari" value="{{ $filters['dari'] }}" class="input">
    </div>
    <div>
        <label class="label" for="sampai">Sampai tanggal</label>
        <input id="sampai" type="date" name="sampai" value="{{ $filters['sampai'] }}" class="input">
    </div>
    <div>
        <label class="label" for="pelaku">Pelaku</label>
        <select id="pelaku" name="pelaku" class="input">
            <option value="">Semua</option>
            @foreach ($actors as $actor)
                <option value="{{ $actor->id }}" @selected($filters['pelaku'] === $actor->id)>{{ $actor->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="aksi">Aksi</label>
        <select id="aksi" name="aksi" class="input">
            <option value="">Semua</option>
            @foreach ($actions as $code => $label)
                <option value="{{ $code }}" @selected($filters['aksi'] === $code)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="target">Target</label>
        <input id="target" name="target" value="{{ $filters['target'] }}" class="input">
    </div>
    <div>
        <label class="label" for="hasil">Hasil</label>
        <select id="hasil" name="hasil" class="input">
            <option value="">Semua</option>
            @foreach (['Berhasil', 'Gagal'] as $outcome)
                <option value="{{ $outcome }}" @selected($filters['hasil'] === $outcome)>{{ $outcome }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex gap-2 sm:col-span-3 lg:col-span-6">
        <button type="submit" class="btn btn-primary">Terapkan</button>
        <a href="{{ route('admin.activity.index') }}" class="btn btn-secondary">Atur Ulang</a>
    </div>
</form>

<div class="card mt-4">
    @if ($entries->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Tidak ada aktivitas yang cocok.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Riwayat aktivitas</caption>
                <thead><tr><th scope="col">Waktu (WIB)</th><th scope="col">Pelaku</th><th scope="col">Aksi</th><th scope="col">Target</th><th scope="col">Rincian</th><th scope="col">Hasil</th></tr></thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="whitespace-nowrap tabular-nums">{{ LocalTime::dateTime($entry->created_at) }}</td>
                            <td>{{ $entry->actor?->name ?? 'Sistem' }}</td>
                            <td>{{ $entry->actionLabel() }}</td>
                            <td>{{ $entry->target_label }}</td>
                            <td class="min-w-56 text-ink-muted">{{ $entry->description ?: '—' }}</td>
                            <td><span @class(['badge', 'badge-brand' => $entry->outcome === 'Berhasil', 'badge-danger' => $entry->outcome !== 'Berhasil'])>{{ $entry->outcome }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$entries" class="mt-4" />
@endsection
