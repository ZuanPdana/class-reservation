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

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    @forelse ($rooms as $room)
        @php
            $device = $room->activePairing?->device;
            $activeRes = $room->reservations->first();
            $openIncident = $room->incidents->first();
            $lastCmd = $latestCommands[$room->id] ?? null;
        @endphp
        <article @class(['card flex flex-col gap-4 p-5', 'border-red-300' => $openIncident !== null, 'ring-2 ring-brand/40' => $focusRoomId === $room->id])>
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-lg font-semibold">{{ $room->name }}</h2>
                    <p class="text-xs text-ink-muted">{{ $room->code }} · {{ $room->category?->name }} · {{ $room->building ?: $room->location ?: 'Tanpa lokasi' }}</p>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    @if ($device)
                        <span @class(['badge', 'badge-brand' => $device->isConnected(), 'badge-danger' => ! $device->isConnected() && $device->is_active, 'badge-neutral' => ! $device->is_active])>
                            <x-icon :name="$device->isConnected() ? 'wifi' : 'wifi-off'" class="size-3.5" />{{ $device->connectivityLabel() }}
                        </span>
                        <span @class([
                            'badge',
                            'badge-danger' => $device->doorStateLabel() === 'Pintu Terbuka',
                            'badge-brand' => $device->doorStateLabel() === 'Pintu Tertutup',
                            'badge-neutral' => $device->doorStateLabel() === 'Kondisi Belum Diketahui',
                        ])>
                            <x-icon name="door" class="size-3.5" />{{ $device->doorStateLabel() }}
                        </span>
                    @else
                        <span class="badge badge-neutral">Belum Ada Perangkat</span>
                        <span class="badge badge-neutral">Kondisi Belum Diketahui</span>
                    @endif
                </div>
            </div>

            @if ($openIncident)
                <div class="rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-sm text-red-900" role="alert">
                    <p class="font-semibold flex items-center gap-1.5"><x-icon name="alert" class="size-4" /> Pintu belum ditutup · {{ $room->name }}</p>
                    <p class="mt-0.5 text-xs">
                        @if ($openIncident->slot_ends_at)
                            Akhir slot: {{ LocalTime::dateTime($openIncident->slot_ends_at) }} ·
                        @endif
                        Durasi: {{ $openIncident->elapsedLabel() }}. Insiden akan selesai otomatis saat sensor mengirim pembacaan pintu tertutup yang baru.
                    </p>
                </div>
            @endif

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
                    <dt class="text-xs text-ink-muted">Observasi sensor Hall terakhir</dt>
                    <dd class="tabular-nums">{{ $device?->last_sensor_at ? LocalTime::dateTime($device->last_sensor_at) : 'Belum ada data' }}</dd>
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

            <div class="mt-auto border-t border-line pt-3">
                @if ($device && $device->is_active && $device->isConnected())
                    <form method="POST" action="{{ route('manager.doors.unlock', $room) }}" class="flex flex-wrap items-end gap-2"
                        data-confirm="Kirim perintah Buka Kunci ke {{ $room->name }} ({{ $device->device_id }})? Pastikan Anda memiliki alasan yang sah.">
                        @csrf
                        <div class="min-w-48 flex-1">
                            <label for="alasan-{{ $room->id }}" class="label">Alasan buka kunci manual</label>
                            <input id="alasan-{{ $room->id }}" name="alasan" type="text" maxlength="500" required class="input" placeholder="Misal: Membuka akses untuk teknisi AC">
                        </div>
                        <button type="submit" class="btn btn-primary"><x-icon name="key" class="size-4" /> Buka Kunci</button>
                    </form>
                @else
                    <p class="text-xs text-ink-muted">
                        @if (! $device)
                            Buka kunci manual tidak tersedia karena belum ada perangkat IoT yang dipasangkan.
                        @else
                            Buka kunci manual dinonaktifkan karena perangkat sedang {{ strtolower($device->connectivityLabel()) }}.
                        @endif
                    </p>
                @endif
            </div>
        </article>
    @empty
        <div class="card p-6 text-sm text-ink-muted lg:col-span-2">Belum ada ruangan dalam cakupan Anda.</div>
    @endforelse
</div>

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
