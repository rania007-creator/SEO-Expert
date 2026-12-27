@if ($d['rows'] === [])
    <p class="empty">{{ __('No open recommendations.') }}</p>
@else
    <p>{{ trans_choice('{1} One open recommendation.|[2,*] :n open recommendations.', $d['total'], ['n' => number_format($d['total'])]) }}</p>
    <table class="data"><thead><tr><th style="width: 52%;">{{ __('Recommendation') }}</th><th>{{ __('Priority') }}</th><th>{{ __('Impact') }}</th><th>{{ __('Effort') }}</th></tr></thead><tbody>
        @foreach ($d['rows'] as $r)<tr><td>{{ $r['title'] }}</td><td>{{ $r['priority'] }}</td><td>{{ $r['impact'] }}</td><td>{{ $r['effort'] }}</td></tr>@endforeach
    </tbody></table>
@endif
