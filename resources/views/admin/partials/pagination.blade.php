@if($paginator->hasPages() || ($showSinglePage ?? false))
    @php($paginator = $paginator->onEachSide(1))
    <nav class="admin-pagination" aria-label="{{ $label }}">
        @if($paginator->onFirstPage())
            <span class="admin-pagination__item is-disabled" aria-disabled="true" aria-label="Previous page"><i class="bi bi-chevron-left"></i>@if($hideDirectionTextAtMobile ?? false)<span class="rv-page-text">Previous</span>@else Previous @endif</span>
        @else
            <a class="admin-pagination__item" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page"><i class="bi bi-chevron-left"></i>@if($hideDirectionTextAtMobile ?? false)<span class="rv-page-text">Previous</span>@else Previous @endif</a>
        @endif
        @foreach($paginator->linkCollection()->slice(1, -1) as $pageLink)
            @if($pageLink['url'] === null)
                <span class="admin-pagination__item is-disabled" aria-hidden="true">{{ $pageLink['label'] }}</span>
            @elseif($pageLink['active'])
                <span class="admin-pagination__item is-active" aria-current="page">{{ $pageLink['label'] }}</span>
            @else
                <a class="admin-pagination__item" href="{{ $pageLink['url'] }}" aria-label="Go to page {{ $pageLink['page'] }}">{{ $pageLink['label'] }}</a>
            @endif
        @endforeach
        @if($paginator->hasMorePages())
            <a class="admin-pagination__item" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">@if($hideDirectionTextAtMobile ?? false)<span class="rv-page-text">Next</span>@else Next @endif<i class="bi bi-chevron-right"></i></a>
        @else
            <span class="admin-pagination__item is-disabled" aria-disabled="true" aria-label="Next page">@if($hideDirectionTextAtMobile ?? false)<span class="rv-page-text">Next</span>@else Next @endif<i class="bi bi-chevron-right"></i></span>
        @endif
    </nav>
@endif
