@extends('layouts.admin')

@section('title', 'Kode Akses')

@section('content')
@use('App\Services\LocalTime')
<h1 class="page-title">Kode Akses</h1>
<p class="text-sm text-ink-muted">Kode akses bersifat pribadi, berubah setiap 30 detik, dan tidak disimpan di peramban. Pastikan tidak membagikan kode Anda kepada orang lain.</p>

<section class="mt-5" aria-labelledby="active-grants-title">
    <h2 id="active-grants-title" class="section-title">Akses Reservasi & Kode Sementara Saya</h2>
    @if ($grants->isEmpty())
        <div class="card mt-3 p-6 text-sm text-ink-muted">
            <p>Belum ada akses aktif atau mendatang saat ini.</p>
            <a href="{{ route('rooms.index') }}" class="btn btn-secondary btn-sm mt-3">Cari Ruang</a>
        </div>
    @else
        <div class="mt-3 grid gap-4 lg:grid-cols-2">
            @foreach ($grants as $item)
                @php
                    $grant = $item['grant'];
                    $eval = $item['evaluation'];
                @endphp
                <article class="card p-5" x-data="accessCodeCard(
                    @js(route('tenant.access.code', $grant)),
                    @js($eval['state']),
                    @js($eval['label']),
                    @js($eval['message'])
                )">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-semibold">{{ $grant->room->name }}</h3>
                            <p class="text-xs text-ink-muted">
                                {{ $grant->type === 'temporary' ? 'Kode Sementara' : ($grant->reservation?->reference ?? 'Reservasi') }}
                                · {{ LocalTime::range($grant->starts_at, $grant->ends_at) }}
                            </p>
                        </div>
                        <span class="badge" :class="{
                            'badge-brand': ['active_code', 'active_enter'].includes(state),
                            'badge-warning': ['not_yet_active', 'code_used'].includes(state),
                            'badge-danger': ['cancelled', 'revoked', 'disconnected', 'expired'].includes(state),
                            'badge-neutral': !['active_code', 'active_enter', 'not_yet_active', 'code_used', 'cancelled', 'revoked', 'disconnected', 'expired'].includes(state),
                        }" x-text="label">{{ $eval['label'] }}</span>
                    </div>

                    <p class="mt-3 text-sm text-ink-muted" x-text="message">{{ $eval['message'] }}</p>

                    <template x-if="code && ['active_code', 'active_enter'].includes(state)">
                        <div class="mt-4 rounded-xl border border-brand/30 bg-brand-soft p-4 text-center">
                            <p class="text-xs font-semibold uppercase tracking-wide text-brand-strong">Kode 6 Digit</p>
                            <p class="mt-1 font-mono text-4xl font-bold tracking-[0.28em] text-ink tabular-nums" x-text="code"></p>
                            <p class="mt-2 text-xs text-ink-muted tabular-nums">
                                Berganti dalam <strong x-text="secondsRemaining"></strong> detik
                                @if ($grant->type === 'temporary')
                                    · Masa kode tersisa <strong x-text="grantSecondsRemaining"></strong> detik
                                @endif
                            </p>
                        </div>
                    </template>

                    <div class="mt-3 flex items-center justify-between gap-2 text-xs">
                        @if ($grant->reservation)
                            <a href="{{ route('reservations.show', $grant->reservation) }}" class="font-semibold text-brand hover:underline">Lihat detail reservasi</a>
                        @else
                            <span class="text-ink-muted">Berlaku hingga {{ LocalTime::time($grant->ends_at) }} WIB</span>
                        @endif
                        <button type="button" class="font-semibold text-brand hover:underline" @click="refresh()">Periksa ulang</button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>

<section class="mt-8" aria-labelledby="temp-grant-title">
    <h2 id="temp-grant-title" class="section-title">Minta Kode Sementara</h2>
    <p class="text-sm text-ink-muted">Untuk ruangan terbuka dan kosong dalam kategori akses Anda. Kode berlaku 2 menit dan otomatis dibatasi hingga jam tutup atau reservasi berikutnya.</p>

    @if (! $hasCategories)
        <div class="card mt-3 p-6 text-sm">
            Anda belum memiliki akses kategori ruang. Hubungi pengelola untuk mendapatkan akses.
        </div>
    @elseif ($freeRooms->isEmpty())
        <div class="card mt-3 p-6 text-sm text-ink-muted">
            Tidak ada ruangan dalam kategori Anda yang sedang terbuka dan kosong saat ini.
        </div>
    @else
        <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($freeRooms as $room)
                <article class="card flex flex-col gap-3 p-4">
                    <div>
                        <p class="text-xs font-semibold text-brand-strong">{{ $room->category?->name }}</p>
                        <h3 class="font-semibold">{{ $room->name }}</h3>
                        <p class="text-xs text-ink-muted">{{ $room->code }} · {{ $room->building ?: $room->location ?: '—' }}</p>
                    </div>
                    <form method="POST" action="{{ route('tenant.access.temporary', $room) }}" class="mt-auto">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm w-full"><x-icon name="key" class="size-4" /> Minta Kode Sementara</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
</section>
@endsection
