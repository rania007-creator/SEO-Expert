@if ($d['ranking'] === 0)
    <p class="empty">{{ __('No ranking keywords yet. Connect Search Console and refresh the keywords.') }}</p>
@else
    <table class="tiles"><tr>
        <td><div class="label">{{ __('Ranking keywords') }}</div><div class="value">{{ number_format($d['ranking']) }}</div></td>
        <td><div class="label">{{ __('Top 3') }}</div><div class="value">{{ number_format($d['top3']) }}</div></td>
        <td><div class="label">{{ __('Top 10') }}</div><div class="value">{{ number_format($d['top10']) }}</div></td>
        <td><div class="label">{{ __('Top 20') }}</div><div class="value">{{ number_format($d['top20']) }}</div></td>
        <td><div class="label">{{ __('Improving') }}</div><div class="value up">{{ number_format($d['improving']) }}</div></td>
        <td><div class="label">{{ __('Declining') }}</div><div class="value down">{{ number_format($d['declining']) }}</div></td>
    </tr></table>
    @if ($d['chart'])<img class="chart" src="{{ $d['chart'] }}" alt="{{ __('Keywords by ranking position') }}">@endif
@endif
@if ($d['quick_wins'] !== [])
    <h3>{{ __('Top quick wins') }}</h3>
    <table class="data"><thead><tr><th style="width: 40%;">{{ __('Keyword') }}</th><th style="width: 30%;">{{ __('Page') }}</th><th class="num">{{ __('Position') }}</th><th class="num">{{ __('Est. extra clicks') }}</th></tr></thead><tbody>
        @foreach ($d['quick_wins'] as $q)<tr><td>{{ $q['keyword'] }}</td><td class="url">{{ $q['page'] }}</td><td class="num">{{ number_format($q['position'], 1) }}</td><td class="num">+{{ number_format($q['gain']) }}</td></tr>@endforeach
    </tbody></table>
@endif
@foreach (['up' => __('Biggest improvements'), 'down' => __('Biggest drops')] as $dir => $title)
    @if (($d['movers'][$dir] ?? []) !== [])
        <h3>{{ $title }}</h3>
        <table class="data"><thead><tr><th style="width: 60%;">{{ __('Keyword') }}</th><th class="num">{{ __('Before') }}</th><th class="num">{{ __('Now') }}</th></tr></thead><tbody>
            @foreach ($d['movers'][$dir] as $m)<tr><td>{{ $m['query'] }}</td><td class="num">{{ number_format($m['prev_position'], 1) }}</td><td class="num">{{ number_format($m['position'], 1) }}</td></tr>@endforeach
        </tbody></table>
    @endif
@endforeach
@if ($d['top_queries'] !== [])
    <h3>{{ __('Top queries in this period') }}</h3>
    <table class="data"><thead><tr><th style="width: 52%;">{{ __('Query') }}</th><th class="num">{{ __('Clicks') }}</th><th class="num">{{ __('Impressions') }}</th><th class="num">{{ __('Position') }}</th></tr></thead><tbody>
        @foreach ($d['top_queries'] as $r)<tr><td>{{ $r['label'] }}</td><td class="num">{{ number_format($r['clicks']) }}</td><td class="num">{{ number_format($r['impressions']) }}</td><td class="num">{{ number_format($r['position'], 1) }}</td></tr>@endforeach
    </tbody></table>
@endif
