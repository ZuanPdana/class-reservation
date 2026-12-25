@extends('layouts.admin')

@section('title', 'Jadwal '.$room->name)

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('manager.rooms.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke daftar ruang</a>
<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="page-title">Jadwal {{ $room->name }}</h1>
        <p class="text-sm text-ink-muted">{{ $room->code }} · {{ $room->category?->name }} · Semua waktu dalam WIB (Asia/Jakarta)</p>
    </div>
    <a href="{{ route('manager.rooms.edit', $room) }}" class="btn btn-secondary">Pengaturan Ruang</a>
</div>

<div class="mt-4 grid gap-6 lg:grid-cols-12">
    <section class="card p-5 lg:col-span-7" aria-labelledby="hours-title" x-data="{
        rows: @js(
            $hours->flatten()->map(fn ($h) => [
                'day_of_week' => (int) $h->day_of_week,
                'starts_at' => substr((string) $h->starts_at, 0, 5),
                'ends_at' => substr((string) $h->ends_at, 0, 5),
            ])->values()->all() ?: [['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '16:00']]
        ),
        add() { this.rows.push({ day_of_week: 1, starts_at: '08:00', ends_at: '16:00' }); },
        remove(index) { this.rows.splice(index, 1); },
    }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="hours-title" class="section-title">Jam Operasional Mingguan</h2>
            <button type="button" class="btn btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="size-4" /> Tambah Periode</button>
        </div>
        <p class="mt-1 text-sm text-ink-muted">Anda dapat menambahkan beberapa periode pada hari yang sama (misal pagi dan sore).</p>

        <form method="POST" action="{{ route('manager.rooms.hours.update', $room) }}" class="mt-4 grid gap-3">
            @csrf
            @method('PUT')
            <template x-for="(row, index) in rows" :key="index">
                <div class="flex flex-wrap items-end gap-2 rounded-lg border border-line bg-canvas/60 p-3">
                    <div class="min-w-32 flex-1">
                        <label :for="'day-' + index" class="label">Hari</label>
                        <select :id="'day-' + index" :name="'periods[' + index + '][day_of_week]'" x-model.number="row.day_of_week" class="input">
                            @foreach ($days as $num => $name)
                                <option value="{{ $num }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label :for="'start-' + index" class="label">Mulai</label>
                        <input :id="'start-' + index" type="time" :name="'periods[' + index + '][starts_at]'" x-model="row.starts_at" required class="input w-auto">
                    </div>
                    <div>
                        <label :for="'end-' + index" class="label">Selesai</label>
                        <input :id="'end-' + index" type="time" :name="'periods[' + index + '][ends_at]'" x-model="row.ends_at" required class="input w-auto">
                    </div>
                    <button type="button" class="btn btn-danger btn-sm" @click="remove(index)" aria-label="Hapus periode"><x-icon name="x" class="size-4" /></button>
                </div>
            </template>
            @error('periods')<p class="field-error">{{ $message }}</p>@enderror

            @if ($upcomingAffected->isNotEmpty())
                <label class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    <input type="checkbox" name="konfirmasi_bentrok" value="1" class="mt-0.5 accent-amber-700">
                    <span>Saya menyadari terdapat {{ $upcomingAffected->count() }} reservasi mendatang dan akan menyelesaikannya secara eksplisit jika terdampak.</span>
                </label>
            @endif

            <button type="submit" class="btn btn-primary w-fit"><x-icon name="check" class="size-4" /> Simpan Jam Operasional</button>
        </form>
    </section>

    <section class="card p-5 lg:col-span-5" aria-labelledby="exception-title">
        <h2 id="exception-title" class="section-title">Penutupan / Jadwal Khusus</h2>
        <p class="mt-1 text-sm text-ink-muted">Atur tanggal libur, pemeliharaan, atau jam khusus pada tanggal tertentu.</p>

        <form method="POST" action="{{ route('manager.rooms.exceptions.store', $room) }}" class="mt-4 grid gap-3" x-data="{ closed: {{ old('is_closed', true) ? 'true' : 'false' }} }">
            @csrf
            <div>
                <label for="exc-date" class="label">Tanggal</label>
                <input id="exc-date" type="date" name="date" value="{{ old('date', $previewDate ?: now('Asia/Jakarta')->toDateString()) }}" required class="input">
                @error('date')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="is_closed" value="1" x-model="closed" class="accent-brand">
                Tutup sepanjang hari (libur / pemeliharaan)
            </label>
            <div x-show="!closed" class="grid grid-cols-2 gap-3">
                <div>
                    <label for="exc-start" class="label">Mulai</label>
                    <input id="exc-start" type="time" name="starts_at" value="{{ old('starts_at', '08:00') }}" class="input">
                </div>
                <div>
                    <label for="exc-end" class="label">Selesai</label>
                    <input id="exc-end" type="time" name="ends_at" value="{{ old('ends_at', '12:00') }}" class="input">
                </div>
            </div>
            <div>
                <label for="exc-reason" class="label">Alasan</label>
                <input id="exc-reason" type="text" name="reason" maxlength="255" value="{{ old('reason') }}" required class="input" placeholder="Misal: Perbaikan AC">
                @error('reason')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-start gap-2 text-xs text-ink-muted">
                <input type="checkbox" name="konfirmasi_pengecualian" value="1" class="mt-0.5 accent-amber-700">
                Konfirmasi penyimpanan meskipun ada reservasi pada tanggal tersebut (reservasi tetap perlu dibatalkan secara eksplisit).
            </label>
            <button type="submit" class="btn btn-primary w-fit">Simpan Pengecualian</button>
        </form>

        <h3 class="mt-6 text-sm font-semibold">Daftar Pengecualian</h3>
        <ul class="mt-2 divide-y divide-line">
            @forelse ($exceptions as $exception)
                <li class="flex items-center justify-between gap-2 py-2.5 text-sm">
                    <div>
                        <p class="font-semibold">{{ $exception->date->isoFormat('D MMM YYYY') }} ·
                            @if ($exception->is_closed)
                                <span class="badge badge-danger">Tutup</span>
                            @else
                                <span class="badge badge-warning">{{ substr((string) $exception->starts_at, 0, 5) }}–{{ substr((string) $exception->ends_at, 0, 5) }}</span>
                            @endif
                        </p>
                        <p class="text-xs text-ink-muted">{{ $exception->reason }}</p>
                    </div>
                    <form method="POST" action="{{ route('manager.rooms.exceptions.destroy', [$room, $exception]) }}" data-confirm="Hapus pengecualian jadwal tanggal {{ $exception->date->toDateString() }}?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-secondary btn-sm">Hapus</button>
                    </form>
                </li>
            @empty
                <li class="py-3 text-sm text-ink-muted">Belum ada pengecualian jadwal.</li>
            @endforelse
        </ul>
        <x-pagination :paginator="$exceptions" class="mt-3" />
    </section>
</div>
@endsection
