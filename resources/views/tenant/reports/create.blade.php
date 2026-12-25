@extends('layouts.admin')

@section('title', 'Buat Laporan')

@section('content')
<a href="{{ route('tenant.reports.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke Laporan Saya</a>
<h1 class="page-title mt-2">Buat Laporan</h1>
<p class="text-sm text-ink-muted">Penerima Pengelola Ruang akan ditentukan otomatis oleh sistem berdasarkan ruangan yang dipilih.</p>

<form method="POST" action="{{ route('tenant.reports.store') }}" class="card mt-4 grid max-w-2xl gap-4 p-5">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="tujuan" class="label">Penerima laporan</label>
            <select id="tujuan" name="tujuan" required class="input">
                <option value="pengelola" @selected(old('tujuan', 'pengelola') === 'pengelola')>Pengelola Ruang</option>
                <option value="admin" @selected(old('tujuan') === 'admin')>Admin</option>
            </select>
            @error('tujuan')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="type" class="label">Jenis kendala</label>
            <select id="type" name="type" required class="input">
                @foreach ($issueTypes as $val => $label)
                    <option value="{{ $val }}" @selected(old('type') === $val)>{{ $label }}</option>
                @endforeach
            </select>
            @error('type')<p class="field-error">{{ $message }}</p>@enderror
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="room_id" class="label">Ruangan terkait</label>
            <select id="room_id" name="room_id" class="input">
                <option value="">Pilih ruangan (wajib untuk Pengelola)</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->id }}" @selected((int) old('room_id', $prefillRoomId) === $room->id)>{{ $room->name }} ({{ $room->code }})</option>
                @endforeach
            </select>
            @error('room_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="reservation_id" class="label">Reservasi terkait (opsional)</label>
            <select id="reservation_id" name="reservation_id" class="input">
                <option value="">Tidak terkait reservasi tertentu</option>
                @foreach ($reservations as $res)
                    <option value="{{ $res->id }}" @selected((int) old('reservation_id', $prefillReservationId) === $res->id)>{{ $res->reference }} · {{ $res->room->name }}</option>
                @endforeach
            </select>
            @error('reservation_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
    </div>

    <div>
        <label for="subject" class="label">Subjek</label>
        <input id="subject" name="subject" type="text" maxlength="150" required value="{{ old('subject') }}" class="input" placeholder="Ringkasan singkat kendala">
        @error('subject')<p class="field-error">{{ $message }}</p>@enderror
    </div>

    <div>
        <label for="description" class="label">Deskripsi lengkap</label>
        <textarea id="description" name="description" rows="5" maxlength="5000" required class="input" placeholder="Jelaskan kronologi atau detail kendala yang Anda alami">{{ old('description') }}</textarea>
        @error('description')<p class="field-error">{{ $message }}</p>@enderror
    </div>

    <div class="flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Kirim Laporan</button>
        <a href="{{ route('tenant.reports.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>
@endsection
