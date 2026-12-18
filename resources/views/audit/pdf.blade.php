<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Audit issues') }} — {{ $project->domain }}</title>
    <style>
        @page { margin: 30px 30px 44px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0 0 2px; }
        .muted { color: #6b7280; }
        .summary { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 12px -6px 14px; }
        .summary td { border: 1px solid #e5e7eb; border-radius: 6px; padding: 7px 9px; background: #f9fafb; }
        .summary .label { font-size: 8px; text-transform: uppercase; color: #6b7280; }
        .summary .value { font-size: 14px; font-weight: bold; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.data th { background: #f3f4f6; text-align: left; font-size: 8px; text-transform: uppercase; color: #6b7280; padding: 6px 5px; border-bottom: 1px solid #d1d5db; }
        table.data td { padding: 5px; border-bottom: 1px solid #e5e7eb; vertical-align: top; word-wrap: break-word; }
        .num { text-align: right; }
        .ok { color: #15803d; } .redirect { color: #1d4ed8; } .bad { color: #b91c1c; } .warn { color: #b45309; }
        table.data thead { display: table-header-group; }
        table.data tr { page-break-inside: avoid; }
        table.data tbody tr:nth-child(even) td { background: #fafafa; }
        table.data td, table.data th { border-left: 1px solid #e5e7eb; border-right: 1px solid #e5e7eb; }
        .url { word-break: break-all; word-wrap: break-word; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; text-align: center; font-size: 8px; color: #6b7280; }
        .pagenum:before { content: counter(page); }
        .note { margin-top: 8px; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="footer">{{ $project->domain }} · {{ __('Crawl #:id', ['id' => $crawl->id]) }} · {{ __('Page') }} <span class="pagenum"></span></div>
    <h1>{{ __('Technical audit issues') }} — {{ $project->domain }}</h1>
    <div class="muted">{{ __('Generated :date', ['date' => $generatedAt->format('Y-m-d H:i')]) }} · {{ __('Crawl #:id', ['id' => $crawl->id]) }}</div>
    @if (! empty($activeFilters))
        <div class="note" style="margin-top: 6px">{{ __('Filters applied') }}: {{ collect($activeFilters)->map(fn ($v, $k) => str_replace('_', ' ', $k).' = '.(is_array($v) ? implode('/', $v) : $v))->implode(', ') }}</div>
    @endif

    <table class="summary"><tr>
        <td><div class="label">{{ __('Total issues') }}</div><div class="value">{{ $total }}</div></td>
        @foreach ($severities as $s)
            <td><div class="label">{{ $s->label() }}</div><div class="value">{{ (int) ($bySeverity[$s->value] ?? 0) }}</div></td>
        @endforeach
    </tr></table>

    <table class="data">
        <colgroup><col style="width: 7%"><col style="width: 20%"><col style="width: 7%"><col style="width: 7%"><col style="width: 7%"><col style="width: 27%"><col style="width: 25%"></colgroup>
        <thead><tr><th>{{ __('Rule') }}</th><th>{{ __('Issue') }}</th><th>{{ __('Severity') }}</th><th>{{ __('Status') }}</th><th>{{ __('First seen') }}</th><th>{{ __('URL') }}</th><th>{{ __('Details') }}</th></tr></thead>
        <tbody>
            @foreach ($issues as $i)
                @php($e = (array) $i->evidence)
                <tr>
                    <td>{{ $i->rule_code }}</td>
                    <td>{{ $registry->has($i->rule_code) ? $registry->get($i->rule_code)->title() : $i->rule_code }}@if ($i->is_regression) <span class="warn">({{ __('Regression') }})</span>@endif</td>
                    <td class="{{ in_array($i->severity->value, ['critical', 'high'], true) ? 'bad' : ($i->severity->value === 'medium' ? 'warn' : '') }}">{{ $i->severity->label() }}</td>
                    <td>{{ $i->status->label() }}</td>
                    <td>{{ $i->first_seen_at?->format('Y-m-d') ?? '—' }}</td>
                    <td class="url">{{ $e['url'] ?? '—' }}</td>
                    <td class="url">{{ \Illuminate\Support\Str::limit(trim((string) ($e['details'] ?? (is_scalar($e['current'] ?? null) ? $e['current'] : ''))), 160) ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($total > $max)
        <p class="note">{{ __('Showing the first :max of :total issues. The CSV export contains every issue.', ['max' => $max, 'total' => $total]) }}</p>
    @endif
</body>
</html>
