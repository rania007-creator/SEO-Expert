@if ($d['best_pages'] !== [])
    <h3>{{ __('Best pages by clicks') }}</h3>
    <table class="data"><thead><tr><th style="width: 60%;">{{ __('Page') }}</th><th class="num">{{ __('Clicks') }}</th><th class="num">{{ __('CTR') }}</th></tr></thead><tbody>
        @foreach ($d['best_pages'] as $r)<tr><td class="url">{{ $r['label'] }}</td><td class="num">{{ number_format($r['clicks']) }}</td><td class="num">{{ number_format($r['ctr'] * 100, 2) }}%</td></tr>@endforeach
    </tbody></table>
@endif
@if ($d['weak_pages'] !== [])
    <h3>{{ __('Pages with many impressions and a low CTR') }}</h3>
    <table class="data"><thead><tr><th style="width: 60%;">{{ __('Page') }}</th><th class="num">{{ __('Impressions') }}</th><th class="num">{{ __('CTR') }}</th></tr></thead><tbody>
        @foreach ($d['weak_pages'] as $r)<tr><td class="url">{{ $r['label'] }}</td><td class="num">{{ number_format($r['impressions']) }}</td><td class="num">{{ number_format($r['ctr'] * 100, 2) }}%</td></tr>@endforeach
    </tbody></table>
@endif
<h3>{{ __('Content issues') }}</h3>
@include('reports.pdf._issues-pdf')
