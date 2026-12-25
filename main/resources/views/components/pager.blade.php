@props(['pages'])
@if ($pages->hasPages())
    <nav class="flex flex-wrap items-center justify-between gap-3 px-4 lg:px-0">
        @if ($pages->onFirstPage())<span></span>@else<a href="{{ $pages->previousPageUrl() }}" class="btn btn-2 btn-small">{{ t('pages.prev') }}</a>@endif
        <span>{{ t('pages.at', ['last' => $pages->lastPage(), 'now' => $pages->currentPage()]) }}</span>
        @if ($pages->hasMorePages())<a href="{{ $pages->nextPageUrl() }}" class="btn btn-2 btn-small">{{ t('pages.next') }}</a>@else<span></span>@endif
    </nav>
@endif
