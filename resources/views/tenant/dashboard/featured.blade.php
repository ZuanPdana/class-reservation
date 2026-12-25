@use('App\Services\LocalTime')
@if ($featured)
    @php
        $state = $featured->stateLabel();
        $isActive = $state === 'Berlangsung';
    @endphp
    <section class="card flex flex-wrap items-center justify-between gap-4 border-brand/40 bg-brand-soft/40 p-5" aria-label="{{ $isActive ? 'Reservasi Aktif' : 'Reservasi Berikutnya' }}">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-brand-strong">{{ $isActive ? 'Reservasi Aktif' : 'Reservasi Berikutnya' }}</p>
                <x-state-badge :state="$state" />
            </div>
            <h2 class="mt-1 text-xl font-bold">{{ $featured->room->name }}</h2>
            <p class="text-sm text-ink-muted">
                {{ $featured->room->building ?: $featured->room->location ?: 'Lokasi belum ditentukan' }}
                · {{ LocalTime::date($featured->starts_at) }}
                · {{ LocalTime::range($featured->starts_at, $featured->ends_at) }}
            </p>
            <p class="mt-1 text-xs text-ink-muted">Kode akses bersifat pribadi dan tersedia pada halaman Kode Akses.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($isActive)
                <a href="{{ route('tenant.access.index') }}" class="btn btn-primary"><x-icon name="key" class="size-4" /> Buka Kode Akses</a>
            @endif
            <a href="{{ route('reservations.show', $featured) }}" class="btn btn-secondary">Lihat Detail</a>
        </div>
    </section>
@else
    <section class="card flex flex-wrap items-center justify-between gap-4 p-5" aria-label="Status reservasi">
        <div>
            <p class="text-sm font-semibold">Belum ada reservasi aktif atau mendatang</p>
            <p class="text-sm text-ink-muted">Pilih ruang yang tersedia dalam kategori Anda untuk memesan slot baru.</p>
        </div>
        <a href="{{ route('rooms.index') }}" class="btn btn-primary"><x-icon name="search" class="size-4" /> Cari Ruang</a>
    </section>
@endif
