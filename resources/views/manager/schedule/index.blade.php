@extends('layouts.admin')

@section('title', 'Jadwal Ruang')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="page-title">Jadwal Ruang</h1>
        <p class="text-sm text-ink-muted">Pilih slot terisi untuk membuka detail reservasi, atau pilih slot tersedia untuk mengatur jadwal ruangan.</p>
    </div>
    <a href="{{ route('manager.rooms.index') }}" class="btn btn-secondary">Kelola Ruang</a>
</div>

<div class="mt-4" data-region="schedule-frame" data-fragment-url="{{ route('manager.schedule.fragment') }}">
    @include('admin.schedule.frame')
</div>

@include('admin.schedule.panel')
@endsection
