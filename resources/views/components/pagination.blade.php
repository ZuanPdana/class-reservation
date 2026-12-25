@props(['paginator'])
@if ($paginator->total() > 0)
    <nav role="navigation" aria-label="Navigasi halaman" {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-between gap-3 text-sm']) }}>
        <p class="text-ink-muted tabular-nums">
            Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }} data
        </p>
        @if ($paginator->hasPages())
            <div class="flex items-center gap-2">
                @if ($paginator->onFirstPage())
                    <span class="btn btn-secondary btn-sm opacity-50" aria-disabled="true">Sebelumnya</span>
                @else
                    <a class="btn btn-secondary btn-sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
                <span class="tabular-nums text-ink-muted">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
                @if ($paginator->hasMorePages())
                    <a class="btn btn-secondary btn-sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>
                @else
                    <span class="btn btn-secondary btn-sm opacity-50" aria-disabled="true">Berikutnya</span>
                @endif
            </div>
        @endif
    </nav>
@endif
