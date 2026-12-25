@extends('layouts.admin')

@section('title', 'Notifikasi')

@section('content')
@use('App\Services\LocalTime')
@php
    $isAdmin = auth()->user()->isAdmin();
    $readAllRoute = $isAdmin ? route('admin.notifications.read-all') : route('notifications.read-all');
    $readRoute = fn ($id) => $isAdmin ? route('admin.notifications.read', $id) : route('notifications.read', $id);
@endphp
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="page-title">Notifikasi</h1>
        <p class="text-sm text-ink-muted">Menandai dibaca tidak menyelesaikan laporan atau kendala terkait.</p>
    </div>
    @if ($hasUnread)
        <form method="POST" action="{{ $readAllRoute }}">
            @csrf
            <button type="submit" class="btn btn-secondary">Tandai semua dibaca</button>
        </form>
    @endif
</div>

<ul class="card mt-4 max-w-3xl divide-y divide-line">
    @forelse ($notifications as $notification)
        <li class="flex flex-wrap items-center gap-3 p-4">
            <span @class(['size-2 shrink-0 rounded-full', 'bg-brand' => ! $notification->read_at, 'bg-slate-300' => $notification->read_at])></span>
            <div class="min-w-0 flex-1">
                <p @class(['text-sm', 'font-semibold' => ! $notification->read_at])>{{ $notification->data['title'] ?? 'Notifikasi' }}</p>
                <p class="text-sm text-ink-muted">{{ $notification->data['message'] ?? '' }}</p>
                <p class="text-xs text-ink-muted">{{ LocalTime::dateTime($notification->created_at) }} · {{ $notification->read_at ? 'Sudah dibaca' : 'Belum dibaca' }}</p>
            </div>
            <form method="POST" action="{{ $readRoute($notification->id) }}">
                @csrf
                <button type="submit" class="btn btn-secondary btn-sm">{{ $notification->read_at ? 'Buka' : 'Tandai dibaca & buka' }}</button>
            </form>
        </li>
    @empty
        <li class="p-6 text-sm text-ink-muted">Belum ada notifikasi.</li>
    @endforelse
</ul>
<div class="max-w-3xl"><x-pagination :paginator="$notifications" class="mt-4" /></div>
@endsection
