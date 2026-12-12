<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('On-Page SEO') }} — {{ $project->domain }}</title>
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
    <h1>{{ __('On-Page SEO') }} — {{ $project->domain }}</h1>
    <div class="muted">{{ __('Generated :date', ['date' => $generatedAt->format('Y-m-d H:i')]) }} · {{ __('Crawl #:id', ['id' => $crawl->id]) }}</div>
    @if (! empty($activeFilters))
        <div class="note" style="margin-top: 6px">{{ __('Filters applied') }}: {{ collect($activeFilters)->map(fn ($v, $k) => str_replace('_', ' ', $k).' = '.$v)->implode(', ') }}</div>
    @endif
    <p class="muted" style="margin: 10px 0">{{ __(':n pages', ['n' => $total]) }}</p>

    <table class="data">
        <colgroup><col style="width: 28%"><col style="width: 6%"><col style="width: 26%"><col style="width: 6%"><col style="width: 6%"><col style="width: 6%"><col style="width: 7%"><col style="width: 15%"></colgroup>
        <thead><tr><th>{{ __('URL') }}</th><th class="num">{{ __('Score') }}</th><th>{{ __('Title') }}</th><th class="num">{{ __('Title') }} #</th><th class="num">{{ __('Description') }} #</th><th class="num">H1</th><th class="num">{{ __('Words') }}</th><th>{{ __('Target Keyword') }}</th></tr></thead>
        <tbody>
            @foreach ($pages as $p)
                <tr>
                    <td class="url">{{ $p->url }}</td>
                    <td class="num {{ $p->seo_score === null ? '' : ($p->seo_score < 50 ? 'bad' : ($p->seo_score < 80 ? 'warn' : 'ok')) }}">{{ $p->seo_score ?? '—' }}</td>
                    <td class="url">{{ \Illuminate\Support\Str::limit((string) $p->title, 100) ?: '—' }}</td>
                    <td class="num">{{ mb_strlen(trim((string) $p->title)) }}</td>
                    <td class="num">{{ mb_strlen(trim((string) $p->meta_description)) }}</td>
                    <td class="num">{{ $p->h1_count }}</td>
                    <td class="num">{{ $p->word_count }}</td>
                    <td class="url">{{ $p->target_keyword ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($total > $max)
        <p class="note">{{ __('Showing the first :max of :total pages. The CSV export contains every page.', ['max' => $max, 'total' => $total]) }}</p>
    @endif
</body>
</html>
