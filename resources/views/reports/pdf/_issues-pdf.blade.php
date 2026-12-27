@if (! $d['available'])
    <p class="empty">{{ __('No audited crawl is available yet.') }}</p>
@elseif ($d['rows'] === [])
    <p class="empty">{{ __('No open issues in this group. Well done.') }}</p>
@else
    <p>{{ trans_choice('{1} One open issue in this group.|[2,*] :n open issues in this group.', $d['total'], ['n' => number_format($d['total'])]) }}</p>
    <table class="data"><thead><tr><th style="width: 62%;">{{ __('Issue') }}</th><th>{{ __('Priority') }}</th><th class="num">{{ __('Occurrences') }}</th></tr></thead><tbody>
        @foreach ($d['rows'] as $r)<tr><td>{{ $r['title'] }}</td><td class="{{ $r['bucket'] }}">{{ ucfirst($r['bucket']) }}</td><td class="num">{{ number_format($r['count']) }}</td></tr>@endforeach
    </tbody></table>
@endif
