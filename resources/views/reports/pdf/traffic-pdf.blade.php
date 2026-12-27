@if (! $d['available'])
    <p class="empty">{{ __('No Search Console data for this period. Connect Google from the Integrations page.') }}</p>
@else
    @php($kpis = [['clicks', __('Clicks'), 0, 1], ['impressions', __('Impressions'), 0, 1], ['ctr', __('Average CTR (%)'), 2, 1], ['position', __('Average position'), 1, -1], ['users', __('Organic users'), 0, 1], ['sessions', __('Sessions'), 0, 1]])
    <table class="tiles"><tr>
        @foreach ($kpis as [$k, $label, $dec, $better])
            <td><div class="label">{{ $label }}</div><div class="value">{{ number_format((float) $d['current'][$k], $dec) }}</div>
                <div>@include('reports.pdf._delta-pdf', ['v' => $d['deltas'][$k], 'better' => $better])</div></td>
        @endforeach
    </tr></table>
    <p class="muted">{{ __('Compared with :a – :b.', ['a' => $d['previous_from'], 'b' => $d['previous_to']]) }} {{ __('For the average position a lower number is better.') }}</p>
    @if ($d['chart'])<h3>{{ __('Daily clicks') }}</h3><img class="chart" src="{{ $d['chart'] }}" alt="{{ __('Daily clicks') }}">@endif
    @if ($d['top_pages'] !== [])
        <h3>{{ __('Top pages by clicks') }}</h3>
        <table class="data"><thead><tr><th style="width: 52%;">{{ __('Page') }}</th><th class="num">{{ __('Clicks') }}</th><th class="num">{{ __('Impressions') }}</th><th class="num">{{ __('CTR') }}</th><th class="num">{{ __('Position') }}</th></tr></thead><tbody>
            @foreach ($d['top_pages'] as $r)<tr><td class="url">{{ $r['label'] }}</td><td class="num">{{ number_format($r['clicks']) }}</td><td class="num">{{ number_format($r['impressions']) }}</td><td class="num">{{ number_format($r['ctr'] * 100, 2) }}%</td><td class="num">{{ number_format($r['position'], 1) }}</td></tr>@endforeach
        </tbody></table>
    @endif
@endif
