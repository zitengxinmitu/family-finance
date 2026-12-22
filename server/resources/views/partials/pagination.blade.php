@if ($paginator->hasPages())
    <nav class="pager" aria-label="分页">
        @if ($paginator->onFirstPage())
            <span class="pager-btn disabled">上一页</span>
        @else
            <a class="pager-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">上一页</a>
        @endif

        <span class="pager-info">第 {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }} 页 · 共 {{ $paginator->total() }} 条</span>

        @if ($paginator->hasMorePages())
            <a class="pager-btn" href="{{ $paginator->nextPageUrl() }}" rel="next">下一页</a>
        @else
            <span class="pager-btn disabled">下一页</span>
        @endif
    </nav>
@endif
