@if ($d['rows'] === [])
    <p class="empty">{{ __('No open opportunities right now.') }}</p>
@else
    <p>{{ __(':n open opportunities, worth about :g extra clicks in total.', ['n' => number_format($d['total']), 'g' => number_format($d['total_gain'])]) }}</p>
    <table class="data"><thead><tr><th style="width: 16%;">{{ __('Type') }}</th><th style="width: 34%;">{{ __('Query') }}</th><th style="width: 30%;">{{ __('Page') }}</th><th class="num">{{ __('Extra clicks') }}</th><th class="num">{{ __('Score') }}</th></tr></thead><tbody>
        @foreach ($d['rows'] as $r)<tr><td>{{ $r['type'] }}</td><td>{{ $r['query'] }}</td><td class="url">{{ $r['page'] }}</td><td class="num">+{{ number_format($r['gain']) }}</td><td class="num">{{ $r['score'] }}</td></tr>@endforeach
    </tbody></table>
@endif
