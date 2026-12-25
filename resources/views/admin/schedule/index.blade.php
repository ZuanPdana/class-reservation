@extends('layouts.admin')

@section('title', 'Jadwal Ruang')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="page-title">Jadwal Ruang</h1>
    <a href="{{ route('admin.reservations.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Reservasi</a>
</div>

<div class="mt-4" data-region="schedule-frame" data-fragment-url="{{ route('admin.schedule.fragment') }}">
    @include('admin.schedule.frame')
</div>

@include('admin.schedule.panel')
@endsection
