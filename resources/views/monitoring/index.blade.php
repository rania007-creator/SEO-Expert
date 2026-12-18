{{-- Module 11: Monitoring. Trends from metric_snapshots with markers for completed actions, open alerts and key pages with a problem.
     Read only; the data comes from MonitoringController (no request from the browser except the range links). --}}
@php
    $nf = fn ($v, $d = 0) => $v === null ? '—' : number_format((float) $v, $d);
    $delta = function ($now, $before, bool $lowerIsBetter = false) {
        if ($now === null || $before === null || (float) $before == 0.0) {
            return null;
        }
        $pct = ($now - $before) / abs($before) * 100;
        $good = $lowerIsBetter ? $pct < 0 : $pct > 0;

        return ['text' => ($pct > 0 ? '+' : '').number_format($pct, 0).'%', 'tone' => abs($pct) < 1 ? 'neutral' : ($good ? 'success' : 'danger')];
    };
    $t = $totals['now'];
    $b = $totals['before'];
    $kpis = [
        [__('Clicks'), $nf($t['clicks']), $delta($t['clicks'], $b['clicks'])],
        [__('Impressions'), $nf($t['impressions']), $delta($t['impressions'], $b['impressions'])],
        [__('CTR'), $t['ctr'] === null ? '—' : number_format($t['ctr'] * 100, 2).'%', $delta($t['ctr'], $b['ctr'])],
        [__('Average position'), $nf($t['position'], 1), $delta($t['position'], $b['position'], true)],
        [__('Organic sessions'), $nf($t['sessions']), $delta($t['sessions'], $b['sessions'])],
        [__('Health score'), $nf($t['health_score']), $delta($t['health_score'], $b['health_score'])],
        [__('404 / 5xx pages'), $nf($t['errors_404']).' / '.$nf($t['errors_5xx']), null],
        [__('Changes completed'), $nf($t['actions_completed']), null],
    ];
    $sevTone = ['critical' => 'danger', 'warning' => 'warning', 'info' => 'info'];
    $problemLabel = ['not_found' => __('Not found (404)'), 'server_error' => __('Server error'), 'noindex' => __('Noindex'), 'redirect' => __('Redirects'), 'unreachable' => __('Not reachable')];
    $charts = [
        'search' => ['title' => __('Search Console: clicks and impressions'), 'axes' => ['y' => __('Clicks'), 'y1' => __('Impressions'), 'markers' => 1],
            'sets' => [['label' => __('Clicks'), 'data' => $current['clicks']], ['label' => __('Impressions'), 'data' => $current['impressions'], 'axis' => 'y1']],
            'compare' => ['label' => __('Clicks, previous period'), 'data' => $previous['clicks']]],
        'ctr' => ['title' => __('CTR (%) and average position'), 'axes' => ['y' => __('CTR %'), 'y1' => __('Position'), 'markers' => 1],
            'sets' => [['label' => __('CTR %'), 'data' => array_map(fn ($v) => $v === null ? null : round($v * 100, 2), $current['ctr'])], ['label' => __('Average position'), 'data' => $current['avg_position'], 'axis' => 'y1']],
            'compare' => ['label' => __('CTR %, previous period'), 'data' => array_map(fn ($v) => $v === null ? null : round($v * 100, 2), $previous['ctr'])]],
        'traffic' => ['title' => __('Google Analytics: organic sessions and users'), 'axes' => ['y' => __('Sessions'), 'markers' => 1],
            'sets' => [['label' => __('Organic sessions'), 'data' => $current['sessions']], ['label' => __('Organic users'), 'data' => $current['organic_users']]],
            'compare' => ['label' => __('Sessions, previous period'), 'data' => $previous['sessions']]],
        'health' => ['title' => __('Site health: score and errors'), 'axes' => ['y' => __('Score'), 'y1' => __('Pages'), 'markers' => 1],
            'sets' => [['label' => __('Health score'), 'data' => $current['health_score']], ['label' => __('404 pages'), 'data' => $current['errors_404'], 'axis' => 'y1'], ['label' => __('5xx pages'), 'data' => $current['errors_5xx'], 'axis' => 'y1']],
            'compare' => ['label' => __('Health score, previous period'), 'data' => $previous['health_score']]],
    ];
    $markerSet = ['label' => __('Changes completed'), 'data' => array_map(fn ($v) => $v ? 0.15 : null, $current['actions_completed']), 'type' => 'bar', 'axis' => 'markers', 'colour' => 2];
    $chartCfg = collect($charts)->map(fn ($c) => ['labels' => $labels, 'axes' => $c['axes'],
        'datasets' => array_merge($c['sets'], $compare ? [$c['compare'] + ['compare' => true]] : [], [$markerSet])])->all();
@endphp
<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Monitoring')" :subtitle="$project->name.' · '.$project->domain" icon="bell">
        <a href="{{ route('alerts.index', $project) }}" class="btn-secondary"><x-icon name="exclamation" class="h-5 w-5" />{{ __('Alerts') }}</a>
    </x-page-header></x-slot>

    <script>window.googleChartsReady = window.googleChartsReady || new Promise(function (resolve) { window.__resolveGoogleCharts = resolve; });</script>
    @vite('resources/js/google-explorer.js')

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8"
         x-data="{ cfg: @js($chartCfg), init() { var self = this; window.googleChartsReady.then(function () { Object.keys(self.cfg).forEach(function (k) { var el = self.$refs['c_' + k]; if (el) { window.GoogleCharts.draw(el, self.cfg[k]); } }); }); } }">

        <nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('Date range') }}">
            @foreach ($ranges as $r)
                <a href="{{ route('monitoring.index', ['project' => $project, 'days' => $r, 'compare' => $compare ? 1 : null]) }}" @class(['btn-primary' => $days === $r, 'btn-secondary' => $days !== $r]) @if ($days === $r) aria-current="page" @endif>{{ __(':n days', ['n' => $r]) }}</a>
            @endforeach
            <a href="{{ route('monitoring.index', ['project' => $project, 'days' => $days, 'compare' => $compare ? null : 1]) }}" class="btn-secondary" aria-pressed="{{ $compare ? 'true' : 'false' }}">
                <x-icon name="{{ $compare ? 'check' : 'chart' }}" class="h-5 w-5" />{{ __('Compare with the previous period') }}</a>
        </nav>

        @unless ($hasData)
            <x-crawls.panel tone="info" icon="chart" :title="__('No monitoring data yet')"
                :subtitle="__('Figures are collected once a day from Search Console, Analytics and your crawls. The first values appear tomorrow; older days can be filled in with php artisan monitor:backfill.')" />
        @endunless

        <dl class="grid grid-cols-2 gap-4 md:grid-cols-4">
            @foreach ($kpis as [$label, $value, $d])
                <div class="card p-4">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ $label }}</dt>
                    <dd class="mt-2 flex items-baseline gap-2"><span class="text-2xl font-bold tabular-nums text-ink">{{ $value }}</span>
                        @if ($d)<x-badge :color="$d['tone']" title="{{ __('Against the previous :n days', ['n' => $days]) }}">{{ $d['text'] }}</x-badge>@endif</dd>
                </div>
            @endforeach
        </dl>

        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ($charts as $key => $c)
                <section class="card p-4" aria-labelledby="mc-{{ $key }}">
                    <h2 id="mc-{{ $key }}" class="text-sm font-semibold text-ink">{{ $c['title'] }}</h2>
                    <div class="mt-3 h-64"><canvas x-ref="c_{{ $key }}" role="img" aria-label="{{ $c['title'] }}"></canvas></div>
                </section>
            @endforeach
        </div>
        <p class="text-xs text-muted">{{ __('Green bars at the foot of the charts mark days on which changes were completed. A change and a trend on the same day are a correlation, not proof.') }}</p>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="card space-y-3 p-6" aria-labelledby="m-alerts">
                <div class="flex items-center justify-between gap-2"><h2 id="m-alerts" class="text-base font-semibold text-ink">{{ __('Open alerts') }}</h2>
                    <a href="{{ route('alerts.index', $project) }}" class="link text-sm">{{ __('All alerts') }}</a></div>
                @forelse ($alerts as $a)
                    <a href="{{ route('alerts.index', ['project' => $project, 'open' => $a->id]) }}" class="block rounded-xl border border-line px-3 py-2 hover:bg-surface">
                        <p class="text-sm text-ink"><x-badge :color="$sevTone[$a->severity->value]">{{ $a->severity->label() }}</x-badge> <span class="font-medium">{{ $a->title }}</span></p>
                        <p class="mt-0.5 text-xs text-muted">{{ $a->type->label() }} · {{ $a->last_triggered_at->diffForHumans() }}</p></a>
                @empty
                    <p class="text-sm text-muted">{{ __('No open alerts.') }}</p>
                @endforelse
            </section>

            <section class="card space-y-3 p-6" aria-labelledby="m-keys">
                <h2 id="m-keys" class="text-base font-semibold text-ink">{{ __('Key pages with a problem') }}</h2>
                <p class="text-xs text-muted">{{ $keyPagesChecked ? __('The home page and the pages with the most clicks are checked daily between crawls. Last check: :t', ['t' => \Illuminate\Support\Carbon::parse($keyPagesChecked)->diffForHumans()]) : __('The home page and the pages with the most clicks are checked daily between crawls. Not checked yet.') }}</p>
                @forelse ($keyPages as $k)
                    <div class="rounded-xl border border-line px-3 py-2 text-sm"><p class="break-all text-ink">{{ $k->url }}</p>
                        <p class="mt-0.5 text-xs text-muted"><x-badge :color="in_array($k->problem, ['not_found', 'server_error'], true) ? 'danger' : 'warning'">{{ $problemLabel[$k->problem] ?? $k->problem }}</x-badge>
                            {{ $k->status_code ? __('answers :s', ['s' => $k->status_code]) : '' }} · {{ __(':n clicks in 28 days', ['n' => number_format($k->clicks_28d)]) }}</p></div>
                @empty
                    <p class="text-sm text-muted">{{ __('No problem found on the key pages.') }}</p>
                @endforelse
            </section>
        </div>

        <section class="card space-y-3 p-6" aria-labelledby="m-changes">
            <h2 id="m-changes" class="text-base font-semibold text-ink">{{ __('Changes completed in this period') }}</h2>
            @forelse ($markers as $m)
                <p class="text-sm"><span class="tabular-nums text-muted">{{ $m['date'] }}</span> · <a class="link" href="{{ route('actions.index', ['project' => $project, 'open' => $m['id']]) }}">{{ $m['title'] }}</a>
                    @if ($m['verification'])<x-badge :color="['verified' => 'success', 'failed' => 'danger', 'reverted' => 'danger', 'pending' => 'info'][$m['verification']] ?? 'neutral'">{{ __(ucfirst($m['verification'])) }}</x-badge>@endif</p>
            @empty
                <p class="text-sm text-muted">{{ __('No changes were completed in this period.') }}</p>
            @endforelse
        </section>
    </div>
</x-app-layout>
