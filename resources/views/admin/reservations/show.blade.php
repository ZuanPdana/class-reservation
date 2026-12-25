@extends('layouts.admin')

@section('title', 'Detail '.$reservation->reference)

@section('content')
@use('App\Services\LocalTime')
<a href="{{ $backUrl }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline">
    <x-icon name="chevron-left" class="size-4" /> Kembali ke daftar reservasi
</a>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="page-title">{{ $reservation->reference }}</h1>
    <x-state-badge :state="$reservation->stateLabel()" />
</div>
<div class="card mt-4 max-w-3xl p-5">
    @include('admin.reservations.details')
    <div class="mt-5 flex flex-wrap gap-2">
        <a href="{{ route('admin.schedule.index', ['tanggal' => LocalTime::toLocal($reservation->starts_at)->toDateString()]) }}" class="btn btn-secondary">
            <x-icon name="calendar" class="size-4" /> Lihat di jadwal
        </a>
    </div>
</div>
@endsection
