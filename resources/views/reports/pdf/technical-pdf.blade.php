@if ($d['available'])
    <table class="tiles"><tr>
        <td><div class="label">{{ __('Pages crawled') }}</div><div class="value">{{ number_format($d['pages']) }}</div></td>
        @foreach ($d['status'] as $k => $n)<td><div class="label">{{ __('Status') }} {{ $k }}</div><div class="value">{{ number_format($n) }}</div></td>@endforeach
    </tr></table>
    @if ($d['crawled_on'])<p class="muted">{{ __('From the crawl of :d.', ['d' => $d['crawled_on']]) }}</p>@endif
@endif
@include('reports.pdf._issues-pdf')
