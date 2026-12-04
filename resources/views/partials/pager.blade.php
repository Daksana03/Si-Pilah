@if ($paginator->hasPages())
    <nav class="pager" aria-label="Navigasi halaman" style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; justify-content: flex-end; margin-top: 1rem; font-size: 0.85rem;">
        @if ($paginator->onFirstPage())
            <span style="opacity: 0.45;">&larr; Sebelumnya</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">&larr; Sebelumnya</a>
        @endif

        <span>Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya &rarr;</a>
        @else
            <span style="opacity: 0.45;">Berikutnya &rarr;</span>
        @endif
    </nav>
@endif
