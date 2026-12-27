@if ($d['total'] === 0)
    <p class="empty">{{ __('No approved changes were completed in this period.') }}</p>
@else
    <table class="tiles"><tr>
        <td><div class="label">{{ __('Completed') }}</div><div class="value">{{ number_format($d['total']) }}</div></td>
        <td><div class="label">{{ __('Verified on the live page') }}</div><div class="value up">{{ number_format($d['verified']) }}</div></td>
        <td><div class="label">{{ __('Rolled back') }}</div><div class="value">{{ number_format($d['rolled_back']) }}</div></td>
    </tr></table>
    <table class="data"><thead><tr><th style="width: 46%;">{{ __('Change') }}</th><th>{{ __('Type') }}</th><th>{{ __('Completed') }}</th><th>{{ __('Verification') }}</th></tr></thead><tbody>
        @foreach ($d['rows'] as $r)<tr><td>{{ $r['title'] }}</td><td>{{ $r['type'] }}</td><td>{{ $r['date'] }}</td><td>{{ $r['verification'] }}</td></tr>@endforeach
    </tbody></table>
@endif
