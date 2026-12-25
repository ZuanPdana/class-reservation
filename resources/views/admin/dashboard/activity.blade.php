@use('App\Services\LocalTime')
<div class="card flex h-full flex-col">
    <div class="flex items-center justify-between gap-2 border-b border-line p-4">
        <h2 id="activity-title" class="section-title">Aktivitas Terbaru</h2>
        <a href="{{ route('admin.activity.index') }}" class="text-sm font-semibold text-brand hover:underline" data-focus-key="activity-all">Lihat Semua Aktivitas</a>
    </div>
    @if ($activity === null)
        <p class="p-4 text-sm" role="alert">Aktivitas tidak dapat dimuat.</p>
    @elseif ($activity->isEmpty())
        <p class="p-4 text-sm text-ink-muted">Belum ada aktivitas Admin.</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($activity as $entry)
                <li class="px-4 py-3 text-sm">
                    <p><span class="font-semibold">{{ $entry->actor?->name ?? 'Sistem' }}</span> · {{ $entry->actionLabel() }}</p>
                    <p class="text-ink-muted">{{ $entry->target_label }}</p>
                    <p class="mt-1 flex items-center justify-between gap-2 text-xs text-ink-muted">
                        <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ LocalTime::dateTime($entry->created_at) }}</time>
                        <span @class(['badge', 'badge-brand' => $entry->outcome === 'Berhasil', 'badge-danger' => $entry->outcome !== 'Berhasil'])>{{ $entry->outcome }}</span>
                    </p>
                </li>
            @endforeach
        </ul>
    @endif
</div>
