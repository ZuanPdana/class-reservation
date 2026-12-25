@use('App\Services\LocalTime')
<div class="card flex h-full flex-col">
    <div class="flex items-center justify-between gap-2 border-b border-line p-4">
        <h2 id="activity-title" class="section-title">Aktivitas Ruang Terbaru</h2>
        <a href="{{ route('manager.logs.index') }}" class="text-sm font-semibold text-brand hover:underline" data-focus-key="activity-all">Lihat Log Penggunaan</a>
    </div>
    @if ($activity === null)
        <p class="p-4 text-sm" role="alert">Aktivitas tidak dapat dimuat.</p>
    @elseif ($activity->isEmpty())
        <p class="p-4 text-sm text-ink-muted">Belum ada aktivitas pada ruang yang Anda kelola.</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($activity as $entry)
                <li class="px-4 py-3 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p>
                            <span class="font-semibold">{{ $entry->room?->name ?? 'Ruang' }}</span>
                            · {{ $entry->eventTypeLabel() }}
                            @if ($entry->actor)
                                <span class="text-ink-muted">· {{ $entry->actor->name }}</span>
                            @endif
                        </p>
                        <span @class([
                            'badge',
                            'badge-brand' => in_array($entry->decision, ['allowed', 'granted', 'published', 'executed', 'accepted', 'resolved', 'closed'], true),
                            'badge-danger' => in_array($entry->decision, ['denied', 'rejected', 'failed', 'invalidated', 'open'], true),
                            'badge-neutral' => ! in_array($entry->decision, ['allowed', 'granted', 'published', 'executed', 'accepted', 'resolved', 'closed', 'denied', 'rejected', 'failed', 'invalidated', 'open'], true),
                        ])>{{ $entry->decisionLabel() }}</span>
                    </div>
                    <p class="mt-0.5 text-ink-muted">{{ $entry->reason ?? '—' }}</p>
                    <p class="mt-1 text-xs text-ink-muted">
                        <time datetime="{{ $entry->occurred_at->toIso8601String() }}">{{ LocalTime::dateTime($entry->occurred_at) }}</time>
                        @if ($entry->device) · {{ $entry->device->name }} @endif
                    </p>
                </li>
            @endforeach
        </ul>
    @endif
</div>
