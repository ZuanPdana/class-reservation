@use('App\Services\LocalTime')
<div class="card flex h-full flex-col">
    <div class="flex items-center justify-between gap-2 border-b border-line p-4">
        <h2 id="queue-title" class="section-title">Perlu Ditangani</h2>
        @if ($queue)
            <span class="badge badge-warning tabular-nums">{{ count($queue) }}<span class="sr-only"> hal perlu ditangani</span></span>
        @endif
    </div>

    @if ($queue === null)
        <div class="p-4 text-sm" role="alert">
            <p>Daftar kendala tidak dapat dimuat.</p>
            <a href="?{{ http_build_query(request()->query()) }}" class="btn btn-secondary btn-sm mt-3">Coba Lagi</a>
        </div>
    @elseif ($queue === [])
        <div class="flex flex-1 flex-col items-center justify-center gap-2 p-6 text-center text-sm text-ink-muted">
            <x-icon name="check" class="size-8 text-brand" />
            <p>Semua kendala sudah ditangani</p>
        </div>
    @else
        <ul class="max-h-[32rem] divide-y divide-line overflow-y-auto" data-keep-scroll="queue">
            @foreach ($queue as $item)
                <li class="flex gap-3 p-4">
                    <span @class([
                        'grid size-9 shrink-0 place-items-center rounded-lg',
                        'bg-red-100 text-red-800' => $item['tone'] === 'danger',
                        'bg-amber-100 text-amber-900' => $item['tone'] === 'warning',
                        'bg-slate-100 text-slate-700' => $item['tone'] === 'neutral',
                    ])>
                        <x-icon :name="$item['icon']" />
                        <span class="sr-only">{{ ['danger' => 'Mendesak', 'warning' => 'Perhatian', 'neutral' => 'Informasi'][$item['tone']] }}</span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold">{{ $item['title'] }}</p>
                        <p class="text-sm text-ink-muted">{{ $item['detail'] }}</p>
                        <p class="mt-1 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="text-ink-muted">{{ $item['time'] ? LocalTime::age($item['time']) : '' }}</span>
                            <a href="{{ $item['url'] }}" class="font-semibold text-brand hover:underline" data-focus-key="queue-{{ md5($item['url'].$item['title']) }}">
                                {{ $item['action'] }} <span aria-hidden="true">→</span>
                            </a>
                        </p>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
