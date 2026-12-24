{{-- Previous 1 2 3 Next, Page [picker] of n. Use: $records->links('partials.pagination') --}}
@if($paginator->hasPages())
    <nav class="pager" aria-label="Pages">
        @if($paginator->onFirstPage())
            <span class="btn is-unavailable" aria-disabled="true">‹ Previous</span>
        @else
            <a class="btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Previous</a>
        @endif
        {{-- Three numbers around the current page; the picker reaches the rest. --}}
        @php($firstShown = max(1, min($paginator->currentPage() - 1, $paginator->lastPage() - 2)))
        @foreach($paginator->getUrlRange($firstShown, min($firstShown + 2, $paginator->lastPage())) as $page => $url)
            @if($page === $paginator->currentPage())
                <span class="btn pager-page is-current" aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
            @else
                <a class="btn pager-page" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
            @endif
        @endforeach
        @if($paginator->hasMorePages())
            <a class="btn" href="{{ $paginator->nextPageUrl() }}" rel="next">Next ›</a>
        @else
            <span class="btn is-unavailable" aria-disabled="true">Next ›</span>
        @endif
        @if($paginator->lastPage() > 3)
        <label class="pager-pick">
            <span>Page</span>
            {{-- The picker goes back to the current page first, so the browser's Back button never shows the wrong number. --}}
            <select data-searchable data-search-hint="Page number" autocomplete="off" aria-label="Go to page" onchange="const url = this.value; this.selectedIndex = {{ $paginator->currentPage() - 1 }}; location.href = url;">
                @foreach($paginator->getUrlRange(1, $paginator->lastPage()) as $page => $url)
                    <option value="{{ $url }}" @selected($page === $paginator->currentPage())>{{ $page }}</option>
                @endforeach
            </select>
            <span>of {{ $paginator->lastPage() }}</span>
        </label>
        @endif
    </nav>
@endif
