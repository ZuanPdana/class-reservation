@use('App\Services\LocalTime')
@php
    $date = $filters['date'];
    $link = fn (array $changes): string => '?'.http_build_query(array_filter(
        array_merge(request()->query(), $changes),
        fn ($value): bool => $value !== null && $value !== '',
    ));
    $isToday = $date->isSameDay(LocalTime::now());
@endphp
<div class="card group/schedule" data-schedule data-view="timeline">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line p-4">
        <div>
            <h2 id="schedule-title" class="section-title">{{ $scheduleTitle ?? match ($scheduleMode ?? 'admin') { 'manager' => 'Jadwal Ruang Hari Ini', 'tenant' => 'Ruang Tersedia', default => 'Jadwal Ruang' } }}</h2>
            <p class="text-sm text-ink-muted">{{ LocalTime::date($date) }} · WIB</p>
        </div>
        <div class="hidden rounded-lg border border-line p-0.5 md:flex" role="group" aria-label="Tampilan jadwal">
            <button type="button" class="btn btn-sm aria-pressed:bg-brand-soft aria-pressed:text-brand-strong" data-view-toggle="timeline" aria-pressed="true" title="Garis Waktu">
                <x-icon name="calendar" class="size-4" /> <span class="lg:max-xl:sr-only">Garis Waktu</span>
            </button>
            <button type="button" class="btn btn-sm aria-pressed:bg-brand-soft aria-pressed:text-brand-strong" data-view-toggle="list" aria-pressed="false" title="Daftar">
                <x-icon name="list" class="size-4" /> <span class="lg:max-xl:sr-only">Daftar</span>
            </button>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
        <div class="flex items-center gap-1">
            <a href="{{ $link(['tanggal' => $date->subDay()->toDateString()]) }}" class="btn btn-secondary btn-sm px-2" data-schedule-nav data-focus-key="schedule-prev" aria-label="Tanggal sebelumnya">
                <x-icon name="chevron-left" class="size-4" />
            </a>
            <a href="{{ $link(['tanggal' => null]) }}" class="btn btn-secondary btn-sm" data-schedule-nav data-focus-key="schedule-today" @if ($isToday) aria-current="date" @endif>Hari Ini</a>
            <a href="{{ $link(['tanggal' => $date->addDay()->toDateString()]) }}" class="btn btn-secondary btn-sm px-2" data-schedule-nav data-focus-key="schedule-next" aria-label="Tanggal berikutnya">
                <x-icon name="chevron-right" class="size-4" />
            </a>
        </div>
        <form method="GET" class="flex flex-wrap items-center gap-2" data-schedule-filter>
            @foreach (request()->except(['tanggal', 'kategori', 'lokasi']) as $key => $value)
                @if (is_string($value))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <label class="sr-only" for="schedule-date">Pilih tanggal</label>
            <input id="schedule-date" type="date" name="tanggal" value="{{ $date->toDateString() }}" class="input w-auto py-1.5" data-focus-key="schedule-date">
            <label class="sr-only" for="schedule-category">Filter kategori</label>
            <select id="schedule-category" name="kategori" class="input w-auto max-w-40 py-1.5" data-focus-key="schedule-category">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($filters['category'] === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            <label class="sr-only" for="schedule-location">Filter lokasi</label>
            <select id="schedule-location" name="lokasi" class="input w-auto max-w-40 py-1.5" data-focus-key="schedule-location">
                <option value="">Semua lokasi</option>
                @foreach ($locations as $location)
                    <option value="{{ $location }}" @selected($filters['location'] === $location)>{{ $location }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn btn-secondary btn-sm">Terapkan</button></noscript>
        </form>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
        <ul class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-ink-muted" aria-label="Keterangan warna jadwal">
            <li class="flex items-center gap-1.5"><span class="grid h-4 w-5 place-items-center rounded border border-dashed border-brand text-brand"><x-icon name="plus" class="size-3" /></span> Tersedia</li>
            <li class="flex items-center gap-1.5"><span class="grid h-4 w-5 place-items-center rounded bg-[#2b4a6f] text-white"><x-icon name="calendar" class="size-3" /></span> Dipesan</li>
            <li class="flex items-center gap-1.5"><span class="grid h-4 w-5 place-items-center rounded bg-brand text-white"><x-icon name="wifi" class="size-3" /></span> Berlangsung</li>
            <li class="flex items-center gap-1.5"><span class="seg-outside h-4 w-5 rounded"></span> Di Luar Jam Operasional</li>
            <li class="flex items-center gap-1.5"><span class="seg-maintenance grid h-4 w-5 place-items-center rounded"><x-icon name="wrench" class="size-3" /></span> Pemeliharaan</li>
        </ul>
        <div class="ml-auto hidden gap-1 md:flex group-data-[view=list]/schedule:hidden">
            <button type="button" class="btn btn-secondary btn-sm px-2" data-timeline-shift="-1" title="Lihat jam lebih awal">
                <x-icon name="chevron-left" class="size-4" /> <span class="max-xl:sr-only">Lebih awal</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm px-2" data-timeline-shift="1" title="Lihat jam lebih akhir">
                <span class="max-xl:sr-only">Lebih akhir</span> <x-icon name="chevron-right" class="size-4" />
            </button>
        </div>
    </div>

    <div data-region="schedule">
        @include('admin.schedule.board')
    </div>
</div>
