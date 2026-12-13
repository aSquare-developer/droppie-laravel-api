@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <button type="button" class="ghost-action" disabled>Previous</button>
        @else
            <a class="ghost-action" href="{{ $paginator->previousPageUrl() }}">Previous</a>
        @endif

        <span>{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a class="ghost-action" href="{{ $paginator->nextPageUrl() }}">Next</a>
        @else
            <button type="button" class="ghost-action" disabled>Next</button>
        @endif
    </nav>
@endif
