<div class="af-library-pagination">
    <p>Showing {{ number_format($paginator->firstItem() ?? 0) }}@if ($paginator->firstItem() !== $paginator->lastItem())–{{ number_format($paginator->lastItem()) }}@endif of {{ number_format($paginator->total()) }} {{ Str::plural('artifact', $paginator->total()) }}</p>
    @if ($paginator->hasPages())
        <nav class="af-library-page-links" aria-label="Library pagination">
            @if ($paginator->currentPage() > 1)
                <a class="af-secondary-button" href="{{ $paginator->url(min($paginator->currentPage() - 1, $paginator->lastPage())) }}" rel="prev">← Previous pages</a>
            @endif
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span aria-hidden="true">{{ $element }}</span>
                @else
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="af-library-page-number" aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
                        @else
                            <a class="af-library-page-number" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
            @if ($paginator->hasMorePages())
                <a class="af-secondary-button" href="{{ $paginator->nextPageUrl() }}" rel="next">Next pages →</a>
            @endif
        </nav>
    @endif
</div>
