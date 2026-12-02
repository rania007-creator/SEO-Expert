@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex flex-wrap items-center justify-between gap-3 text-sm">
        <p class="text-muted">
            {{ __('Showing') }} <span class="font-semibold text-ink">{{ $paginator->firstItem() }}</span>
            {{ __('to') }} <span class="font-semibold text-ink">{{ $paginator->lastItem() }}</span>
            {{ __('of') }} <span class="font-semibold text-ink">{{ $paginator->total() }}</span> {{ __('results') }}
        </p>

        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="btn-secondary px-3 py-2 opacity-50" aria-disabled="true">{{ __('Previous') }}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-secondary px-3 py-2">{{ __('Previous') }}</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 text-muted">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="btn-primary px-3.5 py-2">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="btn-secondary px-3.5 py-2" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-secondary px-3 py-2">{{ __('Next') }}</a>
            @else
                <span class="btn-secondary px-3 py-2 opacity-50" aria-disabled="true">{{ __('Next') }}</span>
            @endif
        </div>
    </nav>
@endif
