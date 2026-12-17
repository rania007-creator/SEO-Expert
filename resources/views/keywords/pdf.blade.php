<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Keywords') }} — {{ $project->domain }}</title>
    <style>
        @page { margin: 30px 30px 44px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0 0 2px; }
        .muted { color: #6b7280; }
        table.data { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 12px; }
        table.data th { background: #f3f4f6; text-align: left; font-size: 8px; text-transform: uppercase; color: #6b7280; padding: 6px 5px; border-bottom: 1px solid #d1d5db; }
        table.data td { padding: 5px; border-bottom: 1px solid #e5e7eb; vertical-align: top; word-wrap: break-word; }
        table.data td, table.data th { border-left: 1px solid #e5e7eb; border-right: 1px solid #e5e7eb; }
        table.data thead { display: table-header-group; }
        table.data tr { page-break-inside: avoid; }
        table.data tbody tr:nth-child(even) td { background: #fafafa; }
        .num { text-align: right; }
        .url { word-break: break-all; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; text-align: center; font-size: 8px; color: #6b7280; }
        .pagenum:before { content: counter(page); }
        .note { margin-top: 8px; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="footer">{{ $project->domain }} · {{ __('Keywords') }} · {{ __('Page') }} <span class="pagenum"></span></div>
    <h1>{{ __('Keywords') }} — {{ $project->domain }}</h1>
    <div class="muted">{{ __('Generated :date', ['date' => $generatedAt->format('Y-m-d H:i')]) }} · {{ __(':n keywords', ['n' => $total]) }} · {{ __('Position, clicks and impressions: last 28 days') }}</div>
    @if (! empty($activeFilters))
        <div class="note" style="margin-top: 6px">{{ __('Filters applied') }}: {{ collect($activeFilters)->map(fn ($v, $k) => $k.' = '.$v)->implode(', ') }}</div>
    @endif

    <table class="data">
        <thead><tr>
            <th style="width: {{ $hasProvider ? '24%' : '28%' }}">{{ __('Keyword') }}</th><th style="width: 9%">{{ __('Intent') }}</th>
            @if ($hasProvider)<th class="num" style="width: 7%">{{ __('Volume') }}</th><th class="num" style="width: 7%">{{ __('Difficulty') }}</th>@endif
            <th class="num" style="width: 7%">{{ __('Position') }}</th><th class="num" style="width: 7%">{{ __('Previous') }}</th>
            <th class="num" style="width: 7%">{{ __('Clicks') }}</th><th class="num" style="width: 8%">{{ __('Impressions') }}</th><th class="num" style="width: 6%">{{ __('CTR') }}</th>
            <th>{{ __('Ranking URL') }}</th>
        </tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $r['query'] }}</td>
                    <td>{{ $r['intent'] ? ucfirst((string) $r['intent']) : '—' }}</td>
                    @if ($hasProvider)<td class="num">{{ $r['volume'] !== null ? number_format($r['volume']) : '—' }}</td><td class="num">{{ $r['difficulty'] ?? '—' }}</td>@endif
                    <td class="num">{{ $r['position'] !== null ? number_format((float) $r['position'], 1) : '—' }}</td>
                    <td class="num">{{ $r['prev_position'] !== null ? number_format((float) $r['prev_position'], 1) : '—' }}</td>
                    <td class="num">{{ number_format($r['clicks']) }}</td>
                    <td class="num">{{ number_format($r['impressions']) }}</td>
                    <td class="num">{{ $r['impressions'] > 0 ? number_format($r['clicks'] / $r['impressions'] * 100, 2).'%' : '—' }}</td>
                    <td class="url">{{ $r['url'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($total > $max)
        <p class="note">{{ __('Showing the first :max of :total keywords. The CSV export contains every keyword.', ['max' => $max, 'total' => $total]) }}</p>
    @endif
</body>
</html>
