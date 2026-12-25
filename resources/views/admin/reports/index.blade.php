@extends('layouts.admin')

@section('title', 'Laporan Masuk')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Laporan Masuk</h1>
<p class="text-sm text-ink-muted">Laporan yang ditujukan kepada Admin. Laporan untuk Pengelola hanya dilihat Pengelola terkait.</p>

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
    <div class="min-w-52 flex-1">
        <label class="label" for="q">Cari subjek atau pengirim</label>
        <input id="q" type="search" name="q" value="{{ $search }}" class="input">
    </div>
    <div>
        <label class="label" for="status">Status</label>
        <select id="status" name="status" class="input">
            <option value="">Semua status</option>
            @foreach ($statusFilters as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="{{ route('admin.reports.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($reports->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Tidak ada laporan yang cocok.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar laporan</caption>
                <thead>
                    <tr>
                        <th scope="col">Nomor</th>
                        <th scope="col">Subjek</th>
                        <th scope="col">Pengirim</th>
                        <th scope="col">Ruangan</th>
                        <th scope="col">Umur</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td class="whitespace-nowrap"><a class="font-semibold text-brand hover:underline" href="{{ route('admin.reports.show', $report) }}">{{ $report->number() }}</a></td>
                            <td><a class="hover:underline" href="{{ route('admin.reports.show', $report) }}">{{ $report->subject }}</a></td>
                            <td>{{ $report->submitter->name }}</td>
                            <td>{{ $report->room?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ LocalTime::age($report->created_at) }}</td>
                            <td><span @class(['badge', 'badge-warning' => $report->status === 'Baru', 'badge-info' => $report->status === 'Diproses', 'badge-brand' => $report->status === 'Selesai'])>{{ $report->status }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$reports" class="mt-4" />
@endsection
