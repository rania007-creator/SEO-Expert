@if (! $d['available'])
    <p class="empty">{{ __('No audited crawl is available yet, so there is no health score. Run a crawl from Crawl & Audit.') }}</p>
@else
    <table class="tiles"><tr>
        <td><div class="label">{{ __('Health score') }}</div><div class="value">{{ $d['score'] }} / 100</div><div class="muted">{{ $d['grade'] }}</div></td>
        @foreach ($d['groups'] as $g)<td><div class="label">{{ $g['label'] }}</div><div class="value">{{ $g['available'] ? $g['score'] : '—' }}</div>@if (! $g['available'])<div class="muted" style="font-size: 7.5px;">{{ $g['hint'] }}</div>@endif</td>@endforeach
    </tr></table>
    @if ($d['previous'] !== null)<p>{{ __('Previous audit: :p / 100.', ['p' => $d['previous']]) }}</p>@endif
    @if ($d['chart'])<h3>{{ __('Health score over the last audits') }}</h3><img class="chart" src="{{ $d['chart'] }}" alt="{{ __('Health score trend') }}">@endif
@endif
