<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Technical Audit')" :subtitle="$project->domain" icon="shield-check">
            @if ($analysed)
                <x-audit.export-menu :csv="route('audit.export', [$project, 'crawl' => $crawl->id])" :json="route('audit.export', [$project, 'crawl' => $crawl->id, 'format' => 'json'])" />
            @endif
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-audit.tabs :project="$project" :crawl="$crawl" />

        @foreach ($notifications as $n)
            <x-crawls.panel tone="info" icon="check-circle" :title="__('Audit ready')" role="status">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span class="text-ink">{{ $n->data['message'] ?? '' }}</span>
                    @if ($loop->first)
                        <form method="POST" action="{{ route('audit.notifications.dismiss', $project) }}">@csrf<button class="btn-secondary" type="submit">{{ __('Dismiss') }}</button></form>
                    @endif
                </div>
            </x-crawls.panel>
        @endforeach

        @if ($crawl === null)
            <x-crawls.panel tone="neutral" icon="search" :title="__('No audit yet')" :subtitle="__('The audit analyses a finished crawl. Run a crawl first, then the results appear here.')">
                <a href="{{ route('crawls.index', $project) }}" class="btn-primary inline-flex"><x-icon name="search" class="h-5 w-5" />{{ __('Go to crawls') }}</a>
            </x-crawls.panel>
        @else
            {{-- Which crawl is shown --}}
            <form method="GET" action="{{ route('audit.overview', $project) }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="crawl" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Crawl') }}</label>
                    <select id="crawl" name="crawl" class="input" onchange="this.form.submit()">
                        @foreach ($crawls as $c)<option value="{{ $c->id }}" @selected($c->id === $crawl->id)>#{{ $c->id }} · {{ ($c->started_at ?? $c->created_at)->format('Y-m-d H:i') }}</option>@endforeach
                    </select>
                </div>
                <noscript><button class="btn-secondary" type="submit">{{ __('Show') }}</button></noscript>
            </form>
            @can('manage', $project)
                @if (! ($crawl->analysis_status?->isActive()))
                    <form method="POST" action="{{ route('audit.analyze', [$project, $crawl]) }}" onsubmit="return confirm(@js(__('Run the audit of this crawl again?')))">
                        @csrf
                        <button class="btn-secondary" type="submit"><x-icon name="reset" class="h-4 w-4" />{{ __('Run audit again') }}</button>
                    </form>
                @endif
            @endcan

            @if (! $analysed)
                @if ($crawl->analysis_status?->isActive())
                    <div class="accent-card space-y-3 p-5 pl-7 sm:p-6 sm:pl-8" style="--tone: var(--color-info)" aria-live="polite"
                         x-data="{ label: @js($crawl->analysis_status->label()), timer: null,
                            async poll() { try { const r = await fetch(@js(route('audit.status', [$project, $crawl])), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }); if (!r.ok) return; const s = await r.json(); this.label = s.label; if (s.finished) { clearInterval(this.timer); window.location.reload(); } } catch (e) {} } }"
                         x-init="timer = setInterval(() => poll(), 3000)">
                        <h2 class="text-base font-semibold text-ink">{{ __('Audit in progress') }} <x-badge color="info"><span x-text="label">{{ $crawl->analysis_status->label() }}</span></x-badge></h2>
                        <p class="text-sm text-muted">{{ __('The pages of this crawl are being checked against the audit rules. This page refreshes when the results are ready.') }}</p>
                    </div>
                @elseif ($crawl->analysis_status === \App\Enums\AnalysisStatus::Failed)
                    <x-crawls.panel tone="danger" icon="exclamation" :title="__('The audit failed')" role="alert"><span class="text-ink">{{ $crawl->analysis_error }}</span></x-crawls.panel>
                @else
                    <x-crawls.panel tone="neutral" icon="shield-check" :title="__('This crawl has not been audited yet')" :subtitle="__('Run the audit to see its issues and health score.')" />
                @endif
            @else
                @php
                    $overall = $score?->overall;
                    $tone = \App\Models\CrawlScore::tone($overall);
                    $parts = [
                        ['technical', __('Technical'), 'cog', __('Crawling, indexing, redirects, links, canonical tags, sitemap and robots.txt.')],
                        ['performance', __('Performance'), 'chart', __('Server response time, page weight and number of files per page.')],
                        ['on_page', __('On-Page'), 'document', __('Titles, descriptions, headings, images and internal links.')],
                        ['content', __('Content'), 'pencil', __('Thin, duplicate and hard to read text.')],
                        ['authority', __('Authority'), 'link', __('Backlinks and domain strength.')],
                    ];
                    $onpage = $crawl->siteFact('onpage');
                @endphp

                <div class="grid gap-6 lg:grid-cols-5">
                    <x-crawls.panel :tone="$tone" icon="shield-check" :title="__('SEO Health Score')" :subtitle="__('Overall score of crawl #:id', ['id' => $crawl->id])" class="lg:col-span-2">
                        {{-- Wraps under the chart when the card is narrow, so the text never squeezes into a thin column. --}}
                        <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
                            <x-audit.gauge :score="$overall" :label="__('SEO health score')" size="h-32 w-32" />
                            <div class="min-w-[11rem] flex-1 space-y-1.5 text-sm">
                                <p class="text-ink">{{ __(':n pages checked', ['n' => $score?->counts['pages'] ?? 0]) }}</p>
                                <p class="text-muted">{{ __(':n open issues', ['n' => $score?->counts['open'] ?? 0]) }}@if (($score?->counts['ignored'] ?? 0) > 0), {{ __(':n ignored', ['n' => $score->counts['ignored']]) }}@endif</p>
                                @if ($comparison && $comparison['scoreChange'] !== null)
                                    <p><x-badge :color="$comparison['scoreChange'] > 0 ? 'success' : ($comparison['scoreChange'] < 0 ? 'danger' : 'neutral')">{{ $comparison['scoreChange'] > 0 ? '+' : '' }}{{ $comparison['scoreChange'] }} {{ __('since crawl #:id', ['id' => $comparison['previous']->id]) }}</x-badge></p>
                                @endif
                                <p class="text-xs text-muted">{{ __('Weighted average of the parts that are available.') }}<x-term :text="__('Each part starts at 100 and loses points for every issue type, in proportion to how many pages are affected. Parts that are not available yet do not count.')" /></p>
                            </div>
                        </div>
                    </x-crawls.panel>
                    <dl class="grid gap-4 sm:grid-cols-2 lg:col-span-3 lg:grid-cols-3">
                        @foreach ($parts as [$key, $label, $icon, $hint])
                            @php($value = $score?->{$key})
                            <x-info-card :label="$label" :icon="$icon" :tone="$value === null ? 'neutral' : \App\Models\CrawlScore::tone($value)" :hint="$value === null ? __('Not available yet') : $hint">
                                @if ($value === null)<span class="text-muted">{{ __('n/a') }}</span>@else{{ $value }}<span class="text-sm font-medium text-muted"> / 100</span>@endif
                            </x-info-card>
                        @endforeach
                    </dl>
                </div>
                <p class="-mt-2 text-xs text-muted">{{ __('Authority needs backlink data from a connected provider and is not part of the score yet.') }}</p>

                @if ($onpage)
                    <x-crawls.panel tone="info" icon="document" :title="__('On-Page Scores')" :subtitle="__('How well the individual pages are optimised.')">
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <dl class="flex flex-wrap gap-x-8 gap-y-3">
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Average page score') }}</dt><dd class="mt-1 text-2xl font-bold text-ink">{{ $onpage['average'] ?? '—' }}</dd></div>
                                @foreach ([['poor', __('Poor'), 'danger'], ['fair', __('Fair'), 'warning'], ['good', __('Good'), 'success']] as [$band, $label, $color])
                                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ $label }}</dt><dd class="mt-1"><a href="{{ route('onpage.index', [$project, 'crawl' => $crawl->id, 'score' => $band]) }}"><x-badge :color="$color">{{ __(':n pages', ['n' => $onpage['bands'][$band]]) }}</x-badge></a></dd></div>
                                @endforeach
                            </dl>
                            <a class="btn-secondary" href="{{ route('onpage.index', [$project, 'crawl' => $crawl->id]) }}"><x-icon name="document" class="h-4 w-4" />{{ __('Open On-Page analysis') }}</a>
                        </div>
                    </x-crawls.panel>
                @endif

                <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    @foreach (\App\Enums\IssueSeverity::cases() as $sev)
                        @php($count = $score?->counts['severity'][$sev->value] ?? 0)
                        <a href="{{ route('audit.issues', [$project, 'crawl' => $crawl->id, 'severity' => $sev->value, 'status' => 'open']) }}" class="block rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                            <x-info-card :label="$sev->label()" :icon="$sev->value === 'info' ? 'check-circle' : 'exclamation'" :tone="$count === 0 ? 'success' : ($sev->color() === 'danger' ? 'danger' : ($sev->color() === 'warning' ? 'warning' : ($sev->color() === 'info' ? 'info' : 'neutral')))" :hint="$count === 0 ? __('Nothing to fix') : __('Open issues')">{{ $count }}</x-info-card>
                        </a>
                    @endforeach
                </dl>

                @if ($comparison)
                    <x-crawls.panel tone="success" icon="chart" :title="__('Changes since crawl #:id', ['id' => $comparison['previous']->id])" :subtitle="__('How the issues differ from the previous audited crawl.')">
                        <dl class="grid gap-4 sm:grid-cols-3">
                            @foreach (['new' => __('New issues'), 'fixed' => __('Fixed issues'), 'regressed' => __('Regressed issues')] as $key => $label)
                                <div class="min-w-0 rounded-xl border border-line bg-surface p-4">
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ $label }}
                                        @if ($key === 'regressed')<x-term :text="__('Issues that were fixed earlier and have come back.')" />@endif</dt>
                                    <dd class="mt-1 text-2xl font-bold text-ink">{{ $comparison[$key]['count'] }}</dd>
                                    @if ($comparison[$key]['count'] > 0)
                                        <ul class="mt-2 space-y-1 text-xs text-muted">
                                            @foreach ($comparison[$key]['sample'] as $i)
                                                <li class="break-all"><x-badge :color="$i->severity->color()">{{ $i->severity->label() }}</x-badge> {{ $registry->has($i->rule_code) ? $registry->get($i->rule_code)->title() : $i->rule_code }} · {{ $i->evidence['url'] ?? '' }}</li>
                                            @endforeach
                                            @if ($comparison[$key]['count'] > $comparison[$key]['sample']->count())<li>{{ __('and :n more', ['n' => $comparison[$key]['count'] - $comparison[$key]['sample']->count()]) }}</li>@endif
                                        </ul>
                                        @if ($key !== 'fixed')<a class="link mt-2 inline-block text-xs" href="{{ route('audit.issues', [$project, 'crawl' => $crawl->id, 'change' => $key === 'new' ? 'new' : 'regressed']) }}">{{ __('View all') }}</a>@endif
                                    @endif
                                </div>
                            @endforeach
                        </dl>
                    </x-crawls.panel>
                @endif

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="card overflow-hidden">
                        <x-crawls.section-head :title="__('Top Issue Types')" :subtitle="__('The most severe open problems of this crawl.')">
                            <a class="link" href="{{ route('audit.issues', [$project, 'crawl' => $crawl->id]) }}">{{ __('View all issues') }}</a>
                        </x-crawls.section-head>
                        <ul class="mt-4 divide-y divide-line border-t border-line text-sm">
                            @forelse ($topIssues as $row)
                                @php($rule = $registry->has($row->rule_code) ? $registry->get($row->rule_code) : null)
                                <li class="flex items-center justify-between gap-3 px-5 py-3">
                                    <a class="link min-w-0 break-words" href="{{ route('audit.rule', [$project, $row->rule_code, 'crawl' => $crawl->id, 'back' => \App\Support\BackLink::current()]) }}">{{ $rule?->title() ?? $row->rule_code }}</a>
                                    <span class="flex shrink-0 items-center gap-2"><x-badge :color="\App\Enums\IssueSeverity::cases()[$row->severity_rank - 1]->color()">{{ \App\Enums\IssueSeverity::cases()[$row->severity_rank - 1]->label() }}</x-badge><span class="tabular-nums text-ink">{{ $row->total }}</span></span>
                                </li>
                            @empty
                                <li class="px-5 py-8 text-center text-muted">{{ __('No open issues. Great work!') }}</li>
                            @endforelse
                        </ul>
                    </div>
                    <div class="card overflow-hidden">
                        <x-crawls.section-head :title="__('Score Trend')" :subtitle="__('Health score of the last audited crawls.')" />
                        <div class="border-t border-line p-5">
                            @if ($trend->count() > 0)
                                <x-audit.trend :points="$trend->map(fn ($t) => ['#'.$t->crawl_id, $t->overall])->all()" />
                                @if ($trend->count() === 1)<p class="mt-2 text-xs text-muted">{{ __('Run another crawl to see how the score changes over time.') }}</p>@endif
                            @else
                                <p class="py-6 text-center text-muted">{{ __('No scores yet.') }}</p>
                            @endif
                        </div>
                    </div>
                </div>

                @if ($vitals->isNotEmpty())
                    <div class="card overflow-hidden">
                        <x-crawls.section-head :title="__('Core Web Vitals')" :subtitle="__('Speed signals from Google PageSpeed Insights for the key pages.')" />
                        <div class="table-scroll mt-4 border-t border-line">
                            <table class="min-w-full text-sm">
                                <thead class="table-head"><tr>
                                    <th scope="col" class="px-5 py-3.5">{{ __('Page') }}</th>
                                    <th scope="col" class="px-5 py-3.5 text-right">{{ __('Score') }}</th>
                                    <th scope="col" class="px-5 py-3.5 text-right">LCP<x-term :text="__('Largest Contentful Paint: how long the main content takes to appear. Good is under 2.5 s.')" /></th>
                                    <th scope="col" class="px-5 py-3.5 text-right">CLS<x-term :text="__('Cumulative Layout Shift: how much the page jumps while loading. Good is under 0.1.')" /></th>
                                    <th scope="col" class="px-5 py-3.5 text-right">FCP</th>
                                    <th scope="col" class="px-5 py-3.5 text-right">TBT</th>
                                </tr></thead>
                                <tbody>
                                    @foreach ($vitals as $v)
                                        @php($m = (array) $v->page_metrics)
                                        <tr class="table-row">
                                            <td class="break-all px-5 py-3"><a class="link" href="{{ route('crawls.pages.show', [$project, $crawl, $v]) }}">{{ $v->url }}</a></td>
                                            <td class="px-5 py-3 text-right tabular-nums"><x-badge :color="\App\Models\CrawlScore::tone($m['performance_score'] ?? null) === 'neutral' ? 'neutral' : \App\Models\CrawlScore::tone($m['performance_score'] ?? null)">{{ $m['performance_score'] ?? '—' }}</x-badge></td>
                                            <td class="px-5 py-3 text-right tabular-nums text-ink">{{ isset($m['lcp_ms']) ? number_format($m['lcp_ms'] / 1000, 1).' s' : '—' }}</td>
                                            <td class="px-5 py-3 text-right tabular-nums text-ink">{{ $m['cls'] ?? '—' }}</td>
                                            <td class="px-5 py-3 text-right tabular-nums text-ink">{{ isset($m['fcp_ms']) ? number_format($m['fcp_ms'] / 1000, 1).' s' : '—' }}</td>
                                            <td class="px-5 py-3 text-right tabular-nums text-ink">{{ isset($m['tbt_ms']) ? $m['tbt_ms'].' ms' : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if ($crawl->rule_errors)
                    <x-crawls.panel tone="warning" icon="exclamation" :title="__('Some checks could not run')" :subtitle="__('The rest of the audit is complete. The details are in the server log.')">
                        <ul class="list-disc space-y-1 ps-5 text-muted">@foreach ($crawl->rule_errors as $err)<li>{{ $registry->has($err['rule']) ? $registry->get($err['rule'])->title() : $err['rule'] }}</li>@endforeach</ul>
                    </x-crawls.panel>
                @endif
            @endif
        @endif
    </div>
</x-app-layout>
