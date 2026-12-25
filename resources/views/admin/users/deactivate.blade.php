@extends('layouts.admin')

@section('title', 'Nonaktifkan '.$account->name)

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('admin.users.edit', $account) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke akun</a>
<h1 class="page-title mt-2">Nonaktifkan {{ $account->name }}?</h1>
<p class="mt-1 max-w-2xl text-sm text-ink-muted">Akun tidak dapat masuk dan sesi aktifnya diakhiri. Riwayat reservasi dan aktivitas tetap tersimpan.</p>

<section class="card mt-4 max-w-3xl">
    <h2 class="section-title border-b border-line p-4">Reservasi terdampak ({{ $reservations->count() }})</h2>
    @if ($reservations->isEmpty())
        <p class="p-4 text-sm text-ink-muted">Tidak ada reservasi berjalan atau mendatang.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th scope="col">Referensi</th><th scope="col">Ruangan</th><th scope="col">Jadwal (WIB)</th><th scope="col">Dampak</th></tr></thead>
                <tbody>
                    @foreach ($reservations as $reservation)
                        <tr>
                            <td>{{ $reservation->reference }}</td>
                            <td>{{ $reservation->room->name }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ LocalTime::shortDate($reservation->starts_at) }} · {{ LocalTime::range($reservation->starts_at, $reservation->ends_at) }}</td>
                            <td>
                                @if ($reservation->starts_at->isFuture())
                                    <span class="badge badge-danger">Dibatalkan</span>
                                @else
                                    <span class="badge badge-warning">Akses dicabut (sedang berlangsung)</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

@if ($orphanedRooms->isNotEmpty())
    <div class="mt-4 max-w-3xl rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
        <p class="font-semibold">Ruangan berikut akan tanpa Pengelola aktif:</p>
        <p>{{ $orphanedRooms->pluck('name')->join(', ') }}</p>
    </div>
@endif

<form method="POST" action="{{ route('admin.users.deactivate', $account) }}" class="mt-4 grid max-w-3xl gap-3">
    @csrf
    <label class="flex items-start gap-2 text-sm">
        <input type="checkbox" name="konfirmasi" value="1" class="mt-0.5 accent-brand" required>
        Saya memahami dampak di atas dan ingin menonaktifkan akun ini.
    </label>
    <div class="flex gap-2">
        <button type="submit" class="btn btn-danger-solid">Nonaktifkan Akun</button>
        <a href="{{ route('admin.users.edit', $account) }}" class="btn btn-secondary">Batal</a>
    </div>
</form>
@endsection
