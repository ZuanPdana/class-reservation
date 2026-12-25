@extends('layouts.admin')

@section('title', 'Pemantauan Pintu')

@section('content')
@use('App\Services\LocalTime')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="page-title">Pemantauan Pintu</h1>
        <p class="text-sm text-ink-muted">Status konektivitas perangkat, pembacaan sensor Hall, dan insiden pintu terbuka untuk ruangan Anda. Sensor Hall hanya melaporkan posisi daun pintu (bukan status bolt).</p>
    </div>
    <a href="{{ route('manager.doors.index') }}" class="btn btn-secondary"><x-icon name="refresh" class="size-4" /> Perbarui</a>
</div>

<x-live-door-status :url="route('door-status.dashboard')">
<div class="mt-4 grid gap-4 lg:grid-cols-2">
    @forelse ($rooms as $room)
        @php
            $device = $room->activePairing?->device;
            $activeRes = $room->reservations->first();
            $lastCmd = $latestCommands[$room->id] ?? null;
        @endphp
        <article @class(['card flex flex-col gap-4 p-5', 'ring-2 ring-brand/40' => $focusRoomId === $room->id])>
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-lg font-semibold">{{ $room->name }}</h2>
                    <p class="text-xs text-ink-muted">{{ $room->code }} · {{ $room->category?->name }} · {{ $room->building ?: $room->location ?: 'Tanpa lokasi' }}</p>
                </div>
                <x-door-status-room :room="$room" :show-incident="true" />
            </div>

            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-ink-muted">Slot aktif</dt>
                    <dd class="font-medium">
                        @if ($activeRes)
                            {{ $activeRes->owner->name }} · {{ LocalTime::range($activeRes->starts_at, $activeRes->ends_at) }}
                        @else
                            <span class="text-ink-muted">Tidak ada slot aktif</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">Heartbeat terakhir</dt>
                    <dd class="tabular-nums">{{ $device?->last_heartbeat_at ? LocalTime::dateTime($device->last_heartbeat_at) : 'Belum pernah' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">Perintah manual terakhir</dt>
                    <dd>
                        @if ($lastCmd)
                            <span class="font-medium">{{ $lastCmd->brokerLabel() }}</span>
                            <span class="block text-xs text-ink-muted">{{ $lastCmd->ackLabel() }} · {{ LocalTime::dateTime($lastCmd->issued_at) }}</span>
                        @else
                            <span class="text-ink-muted">Belum ada perintah</span>
                        @endif
                    </dd>
                </div>
            </dl>

            <div class="mt-auto border-t border-line pt-3"><x-manual-door-control :room="$room" /></div>
        </article>
    @empty
        <div class="card p-6 text-sm text-ink-muted lg:col-span-2">Belum ada ruangan dalam cakupan Anda.</div>
    @endforelse
</div>
</x-live-door-status>

@if ($resolvedIncidents->isNotEmpty())
    <section class="card mt-6 p-5" aria-labelledby="resolved-incidents-title">
        <h2 id="resolved-incidents-title" class="section-title">Riwayat Insiden Selesai</h2>
        <div class="table-wrap mt-3">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Ruang</th>
                        <th scope="col">Dibuka</th>
                        <th scope="col">Ditutup</th>
                        <th scope="col">Durasi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($resolvedIncidents as $incident)
                        <tr>
                            <td class="font-semibold">{{ $incident->room?->name }}</td>
                            <td class="tabular-nums">{{ LocalTime::dateTime($incident->opened_at) }}</td>
                            <td class="tabular-nums">{{ $incident->resolved_at ? LocalTime::dateTime($incident->resolved_at) : '—' }}</td>
                            <td class="tabular-nums">{{ $incident->elapsedLabel() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
@endsection
