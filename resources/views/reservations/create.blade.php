@extends('layouts.admin')

@section('title', 'Buat Reservasi · '.$room->name)

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('rooms.index', ['tanggal' => $date->toDateString()]) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline">
    <x-icon name="chevron-left" class="size-4" /> Kembali ke Cari Ruang
</a>
<h1 class="page-title mt-2">Reservasi {{ $room->name }}</h1>
<p class="text-sm text-ink-muted">
    {{ $room->code }} · {{ $room->category?->name }} · {{ $room->building ?: $room->location ?: 'Lokasi belum ditentukan' }}
    @if ($room->capacity) · Kapasitas {{ $room->capacity }} orang @endif
</p>

<div class="mt-4 grid gap-6 lg:grid-cols-12" x-data="{
    tanggal: @js(old('tanggal', $date->toDateString())),
    mulai: @js(old('mulai', $start)),
    durasi: @js((int) old('durasi', $duration)),
    get selesaiLabel() {
        if (!this.mulai || !this.durasi) return '—';
        const [h, m] = this.mulai.split(':').map(Number);
        const total = h * 60 + m + Number(this.durasi);
        const eh = String(Math.floor(total / 60) % 24).padStart(2, '0');
        const em = String(total % 60).padStart(2, '0');
        return `${this.mulai.replace(':', '.')}–${eh}.${em} WIB`;
    }
}">
    <form method="POST" action="{{ route('reservations.store', $room) }}" class="card grid gap-4 p-5 lg:col-span-7">
        @csrf
        <h2 class="section-title">Pilih Jadwal</h2>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="tanggal" class="label">Tanggal</label>
                <input id="tanggal" name="tanggal" type="date" x-model="tanggal" value="{{ old('tanggal', $date->toDateString()) }}" required class="input">
                @error('tanggal')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="mulai" class="label">Waktu mulai (WIB)</label>
                <input id="mulai" name="mulai" type="time" x-model="mulai" value="{{ old('mulai', $start) }}" required class="input">
                @error('mulai')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="durasi" class="label">Durasi (menit)</label>
                <input id="durasi" name="durasi" type="number" min="15" max="{{ $room->max_duration_minutes }}" step="15" x-model.number="durasi" value="{{ old('durasi', $duration) }}" required class="input">
                @error('durasi')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>

        @if ($startTimes !== [])
            <div>
                <p class="label">Pilihan jam mulai tersedia pada {{ LocalTime::shortDate($date) }}</p>
                <div class="flex flex-wrap gap-1.5">
                    @foreach (array_slice($startTimes, 0, 18) as $option)
                        <button type="button" class="btn btn-secondary btn-sm tabular-nums" :class="mulai === @js($option) && 'border-brand bg-brand-soft text-brand-strong'" @click="mulai = @js($option)">
                            {{ str_replace(':', '.', $option) }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        @foreach ($errors->getMessages() as $field => $messages)
            @if (! in_array($field, ['tanggal', 'mulai', 'durasi'], true))
                <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
                    @foreach ($messages as $message)<p>{{ $message }}</p>@endforeach
                </div>
            @endif
        @endforeach

        <div class="flex flex-wrap items-center gap-2 pt-2">
            <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Konfirmasi Reservasi</button>
            <a href="{{ route('rooms.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>

    <aside class="flex flex-col gap-4 lg:col-span-5">
        <div class="card p-5">
            <h2 class="section-title">Ringkasan Reservasi</h2>
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-[8.5rem_1fr]">
                <dt class="text-ink-muted">Pemilik</dt>
                <dd class="font-semibold">{{ auth()->user()->name }}</dd>
                <dt class="text-ink-muted">Ruangan</dt>
                <dd>{{ $room->name }} ({{ $room->code }})</dd>
                <dt class="text-ink-muted">Tanggal</dt>
                <dd class="tabular-nums" x-text="tanggal">{{ $date->toDateString() }}</dd>
                <dt class="text-ink-muted">Waktu</dt>
                <dd class="tabular-nums" x-text="selesaiLabel">{{ $start }}</dd>
                <dt class="text-ink-muted">Durasi</dt>
                <dd class="tabular-nums"><span x-text="durasi">{{ $duration }}</span> menit</dd>
                @if ($remainingQuota !== null)
                    <dt class="text-ink-muted">Sisa kuota harian</dt>
                    <dd class="tabular-nums">{{ $remainingQuota }} dari {{ $room->daily_booking_limit }} reservasi</dd>
                @endif
                <dt class="text-ink-muted">Mode akses</dt>
                <dd>
                    <span class="badge badge-neutral">{{ $room->access_mode === 'code' ? 'Kode TOTP (6 digit + Enter)' : 'Mode Enter' }}</span>
                </dd>
            </dl>
            <p class="mt-4 text-xs text-ink-muted">
                @if ($room->access_mode === 'code')
                    Masukkan kode 6 digit dari halaman Kode Akses sekali, lalu tekan Enter. Setelah itu, siapa pun di keypad dapat membuka pintu dengan menekan * sampai reservasi berakhir.
                @else
                    Saat jadwal aktif, tekan Enter pada keypad pintu untuk membuka kunci (atau gunakan opsi kode terverifikasi).
                @endif
            </p>
        </div>

        <div class="card p-5">
            <h2 class="section-title">Status Pintu</h2>
            <p class="mb-3 text-xs text-ink-muted">Status berdasarkan pembacaan sensor Hall.</p>
            <x-live-door-status :url="route('rooms.door-status', $room)">
                <x-door-status-room :room="$room" />
            </x-live-door-status>
            @can('controlLock', $room)
                <div class="mt-4 border-t border-line pt-4"><x-manual-door-control :room="$room" /></div>
            @endcan
        </div>

        <div class="card p-5 text-sm">
            <h2 class="section-title">Ketentuan & Informasi Ruang</h2>
            @if ($room->description)
                <p class="mt-2 text-ink-muted">{{ $room->description }}</p>
            @endif
            <ul class="mt-3 grid gap-1 text-xs text-ink-muted">
                <li>• Durasi maksimum: {{ $room->max_duration_minutes }} menit per reservasi.</li>
                <li>• Jendela pemesanan: hingga {{ $room->booking_window_days }} hari ke depan.</li>
                @if ($room->minimum_notice_minutes > 0)
                    <li>• Pemberitahuan minimum: {{ $room->minimum_notice_minutes }} menit sebelumnya.</li>
                @endif
                @if ($room->cutoff_minutes > 0)
                    <li>• Batas akhir pemesanan (cutoff): {{ $room->cutoff_minutes }} menit sebelum mulai.</li>
                @endif
            </ul>
        </div>
    </aside>
</div>
@endsection
