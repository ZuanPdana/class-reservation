@extends('layouts.admin')

@section('title', 'Laporan Saya')

@section('content')
@use('App\Services\LocalTime')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="page-title">Laporan Saya</h1>
        <p class="text-sm text-ink-muted">Sampaikan kendala fasilitas, perangkat, akses, atau jadwal kepada Admin atau Pengelola ruang terkait.</p>
    </div>
    <a href="{{ route('tenant.reports.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Laporan</a>
</div>

<div class="mt-4 flex flex-wrap gap-1.5">
    <a href="{{ route('tenant.reports.index') }}" @class(['btn btn-sm', 'btn-primary' => $status === null, 'btn-secondary' => $status !== null])>Semua</a>
    @foreach (\App\Models\Report::STATUSES as $option)
        <a href="{{ route('tenant.reports.index', ['status' => $option]) }}" @class(['btn btn-sm', 'btn-primary' => $status === $option, 'btn-secondary' => $status !== $option])>{{ $option }}</a>
    @endforeach
</div>

<div class="card mt-4">
    @if ($reports->isEmpty())
        <div class="p-8 text-center text-sm text-ink-muted">
            <p>Belum ada laporan.</p>
            <a href="{{ route('tenant.reports.create') }}" class="btn btn-secondary mt-3">Buat Laporan Pertama</a>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar laporan saya</caption>
                <thead>
                    <tr>
                        <th scope="col">Nomor</th>
                        <th scope="col">Subjek</th>
                        <th scope="col">Penerima</th>
                        <th scope="col">Ruangan</th>
                        <th scope="col">Waktu</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('tenant.reports.show', $report) }}" class="font-semibold text-brand hover:underline">{{ $report->number() }}</a></td>
                            <td><a href="{{ route('tenant.reports.show', $report) }}" class="hover:underline">{{ $report->subject }}</a></td>
                            <td>{{ $report->recipient?->role ?? 'Admin' }}</td>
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
