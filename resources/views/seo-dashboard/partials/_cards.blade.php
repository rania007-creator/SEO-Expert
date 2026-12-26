{{-- The five dashboard questions (health, organic performance, priority issues, keywords, recent activity) plus the summary tiles and the loading, error and new-project states. --}}

{{-- Loading --}}
<div x-show="isLoading" x-cloak class="space-y-6" role="status" aria-live="polite" aria-label="{{ __('Loading the dashboard') }}">
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">@for ($i = 0; $i < 6; $i++)<div class="h-28 animate-pulse rounded-2xl border border-line bg-surface"></div>@endfor</div>
    <div class="grid gap-6 lg:grid-cols-3"><div class="h-72 animate-pulse rounded-2xl border border-line bg-surface lg:col-span-2"></div><div class="h-72 animate-pulse rounded-2xl border border-line bg-surface"></div></div>
    <span class="sr-only">{{ __('Loading…') }}</span>
</div>

{{-- Error --}}
<x-crawls.panel tone="danger" icon="exclamation" x-show="isError" x-cloak :title="__('The dashboard could not be loaded')" :subtitle="__('Something went wrong while reading the summary numbers. Your data is safe. Try again in a moment.')">
    <p class="mb-3 text-sm text-muted" x-show="errorText" x-text="errorText"></p>
    <button type="button" class="btn-primary" @click="reload()"><x-icon name="reset" class="h-5 w-5" />{{ __('Try again') }}</button>
</x-crawls.panel>

{{-- New project: nothing to show yet, so guide the next step --}}
<div x-show="isEmpty" x-cloak class="space-y-6">
    <x-crawls.panel tone="info" icon="home" :title="__('Your dashboard is waiting for data')" :subtitle="__('Once your website is verified and crawled, and Google is connected, this page answers five questions: how healthy is the site, how is organic traffic doing, what to fix first, where the keyword wins are, and what happened recently.')">
        <ol class="grid gap-3 md:grid-cols-3">
            <template x-for="(s, i) in data.next_steps" :key="s.key">
                <li class="rounded-xl border border-line bg-surface p-4">
                    <p class="flex items-center gap-2 text-sm font-semibold text-ink"><span class="flex h-6 w-6 items-center justify-center rounded-full text-xs text-white" :class="s.done ? 'bg-success' : 'bg-action'" x-text="s.done ? '✓' : i + 1"></span><span x-text="s.title"></span></p>
                    <p class="mt-2 text-sm text-muted" x-text="s.text"></p>
                    <a class="link mt-3 inline-block text-sm" x-show="s.key === 'verify'" href="{{ route('projects.show', $project) }}">{{ __('Open the project') }}</a>
                    <a class="link mt-3 inline-block text-sm" x-show="s.key === 'crawl'" href="{{ route('crawls.index', $project) }}">{{ __('Go to Crawl & Audit') }}</a>
                    <a class="link mt-3 inline-block text-sm" x-show="s.key === 'google'" href="{{ route('google.index', $project) }}">{{ __('Go to Google Data') }}</a>
                </li>
            </template>
        </ol>
        <button type="button" class="btn-secondary mt-4" :disabled="refreshing" @click="refresh()"><x-icon name="reset" class="h-5 w-5" /><span x-text="refreshing ? @js(__('Checking…')) : @js(__('Check again'))"></span></button>
    </x-crawls.panel>
</div>

{{-- Data --}}
<div x-show="isData" x-cloak class="space-y-6">
    <x-crawls.panel tone="neutral" icon="document" :title="__('At a glance')" :subtitle="__('The numbers most people look at first.')">
        <dl class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            <template x-for="t in data.summary" :key="t.key">
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="t.label"></dt>
                    <dd class="mt-1.5 text-2xl font-bold tabular-nums text-ink" x-text="num(t.value)"></dd><p class="mt-1 text-xs text-muted" x-text="t.hint"></p></div>
            </template>
        </dl>
    </x-crawls.panel>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- 1. SEO health score --}}
        <x-crawls.panel tone="success" icon="shield-check" :title="__('1. SEO Health Score')" :subtitle="__('One score from 0 to 100 built from five groups.')">
            <p class="text-sm text-muted" x-show="!data.health.available">{{ __('No audited crawl yet, so there is no score. Run a crawl from Crawl & Audit.') }} <a class="link" href="{{ route('crawls.index', $project) }}">{{ __('Go to Crawl & Audit') }}</a></p>
            <div class="flex flex-wrap items-center gap-5" x-show="data.health.available">
                <div class="relative inline-flex h-32 w-32 shrink-0 items-center justify-center" role="img" :aria-label="@js(__('Health score')) + ': ' + data.health.score">
                    <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" aria-hidden="true"><circle cx="60" cy="60" r="52" fill="none" stroke-width="10" class="stroke-line" />
                        <circle cx="60" cy="60" r="52" fill="none" stroke-width="10" stroke-linecap="round" class="transition-all duration-500" :class="{ success: 'stroke-success', warning: 'stroke-warning', danger: 'stroke-danger' }[tone(data.health.score)]" :stroke-dasharray="gaugeLen" :stroke-dashoffset="gaugeOffset" /></svg>
                    <div class="absolute inset-0 flex flex-col items-center justify-center"><span class="text-3xl font-bold leading-none text-ink" x-text="data.health.score"></span><span class="mt-1 text-xs text-muted">/ 100</span></div>
                </div>
                <div class="min-w-0"><p class="text-lg font-semibold text-ink" x-text="data.health.grade"></p>
                    <p class="text-sm" x-show="healthDelta !== null" :class="healthDelta >= 0 ? 'text-success' : 'text-danger'" x-text="(healthDelta >= 0 ? '▲ +' : '▼ ') + healthDelta + ' ' + @js(__('points since the previous crawl'))"></p>
                    <p class="text-sm text-muted" x-show="healthDelta === null">{{ __('This is the first audited crawl.') }}</p></div>
            </div>
            <ul class="mt-5 space-y-3" x-show="data.health.available">
                <template x-for="g in data.health.groups" :key="g.key">
                    <li>
                        <div class="flex items-center justify-between gap-2 text-sm"><span class="font-medium text-ink" x-text="g.label"></span>
                            <span x-show="g.available" class="tabular-nums text-ink"><span x-text="g.score"></span><span class="ml-1 text-xs" x-show="groupDelta(g) !== null" :class="groupDelta(g) >= 0 ? 'text-success' : 'text-danger'" x-text="(groupDelta(g) >= 0 ? '+' : '') + groupDelta(g)"></span></span>
                            <span x-show="!g.available" class="badge badge-neutral">{{ __('Not available') }}</span></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-line" role="progressbar" :aria-label="g.label" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="g.score" x-show="g.available"><div class="h-full rounded-full" :class="{ success: 'bg-success', warning: 'bg-warning', danger: 'bg-danger' }[tone(g.score)]" :style="'width:' + g.score + '%'"></div></div>
                        <p class="mt-1 text-xs text-muted" x-text="g.hint"></p>
                    </li>
                </template>
            </ul>
        </x-crawls.panel>

        {{-- 2. Organic performance --}}
        <x-crawls.panel tone="info" icon="chart" class="lg:col-span-2" :title="__('2. Organic Performance')" :subtitle="__('Search Console and Analytics numbers for the selected range, compared with the period before it.')">
            <p class="text-sm text-muted" x-show="!hasSearch">{{ __('No Search Console or Analytics data has been imported yet. Connect Google to see clicks, impressions and positions.') }} <a class="link" href="{{ route('google.index', $project) }}">{{ __('Go to Google Data') }}</a></p>
            <p class="text-sm text-muted" x-show="hasSearch && range === 'custom' && !perf">{{ __('Choose the first and last day, then Apply.') }}</p>
            <dl class="grid grid-cols-2 gap-3 md:grid-cols-3" x-show="perf">
                <template x-for="k in kpis" :key="k.key">
                    <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="k.label"></dt>
                        <dd class="mt-1 text-xl font-bold tabular-nums text-ink" x-text="k.value"></dd>
                        <p class="mt-0.5 text-xs font-semibold" :class="deltaTone(k)"><span aria-hidden="true" x-text="deltaArrow(k)"></span> <span x-text="k.text"></span> <span class="font-normal text-muted">{{ __('vs previous') }}</span></p></div>
                </template>
            </dl>
            <div x-show="perf">
            <div class="mt-5 flex flex-wrap items-end justify-between gap-3">
                <div role="group" aria-label="{{ __('Chart metric') }}" class="flex flex-wrap gap-2">
                    @foreach ([['clicks', __('Clicks')], ['impressions', __('Impressions')], ['ctr', __('CTR')], ['position', __('Position')]] as [$k, $l])
                        <button type="button" class="badge cursor-pointer" :class="metric === '{{ $k }}' ? 'badge-info' : 'badge-neutral'" :aria-pressed="metric === '{{ $k }}'" @click="metric = '{{ $k }}'">{{ $l }}</button>
                    @endforeach
                </div>
                <button type="button" class="link text-sm" @click="asTable = !asTable" :aria-pressed="asTable" x-text="asTable ? @js(__('Show the chart')) : @js(__('View as a table'))"></button>
            </div>
            <div class="mt-3" x-show="!asTable"><x-google.chart :label="__('Daily trend of the selected metric')" config="trendChart" /></div>
            <p class="mt-1 text-xs text-muted" x-show="!asTable && metric === 'position'">{{ __('A lower position is better.') }}</p>
            <div class="table-scroll mt-3 rounded-xl border border-line" x-show="asTable" x-cloak>
                <table class="w-full text-sm"><caption class="sr-only">{{ __('The latest 14 days of the selected range') }}</caption>
                    <thead class="table-head"><tr><th scope="col" class="px-3 py-2">{{ __('Date') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Clicks') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Impressions') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('CTR') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Position') }}</th></tr></thead>
                    <tbody><template x-for="r in tableRows" :key="r.date"><tr class="table-row"><td class="px-3 py-2 text-ink" x-text="fmtDate(r.date)"></td><td class="px-3 py-2 text-right tabular-nums" x-text="cell(r.clicks)"></td><td class="px-3 py-2 text-right tabular-nums" x-text="cell(r.impressions)"></td><td class="px-3 py-2 text-right tabular-nums" x-text="r.ctr === null ? '—' : cell(r.ctr, 2) + '%'"></td><td class="px-3 py-2 text-right tabular-nums" x-text="cell(r.position, 1)"></td></tr></template></tbody></table>
            </div>
            <p class="mt-1 text-xs text-muted">{{ __('A day without imported data shows as a gap, not as zero.') }}</p>
            </div>
        </x-crawls.panel>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- 3. Priority issues --}}
        <x-crawls.panel tone="danger" icon="exclamation" :title="__('3. Priority Issues')" :subtitle="__('What to fix first, most serious on top.')">
            <dl class="grid grid-cols-3 gap-3">
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Critical') }}</dt><dd class="mt-1 text-2xl font-bold tabular-nums text-danger" x-text="data.issues.critical"></dd></div>
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Important') }}</dt><dd class="mt-1 text-2xl font-bold tabular-nums text-warning" x-text="data.issues.important"></dd></div>
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Opportunities') }}</dt><dd class="mt-1 text-2xl font-bold tabular-nums text-info" x-text="data.issues.opportunity"></dd></div>
            </dl>
            <p class="mt-4 text-sm text-muted" x-show="data.issues.crawl_id === null">{{ __('No audited crawl yet.') }}</p>
            <p class="mt-4 text-sm text-muted" x-show="data.issues.crawl_id !== null && data.issues.top.length === 0">{{ __('No open issues in the latest audit. Well done.') }}</p>
            <ul class="mt-4 divide-y divide-line rounded-xl border border-line" x-show="data.issues.top.length">
                <template x-for="i in data.issues.top" :key="i.code">
                    <li class="flex items-center justify-between gap-3 px-3 py-2.5"><span class="min-w-0"><a class="block break-words text-sm font-medium text-ink hover:underline" :href="i.url" x-text="i.label"></a><span class="block text-xs text-muted" x-text="i.group"></span></span>
                        <span class="flex shrink-0 items-center gap-2"><span class="badge" :class="sevTone(i.severity)" x-text="sevLabel(i.severity)"></span><span class="w-8 text-right text-sm font-semibold tabular-nums text-ink" x-text="i.count"></span></span></li>
                </template>
            </ul>
            <a href="{{ route('audit.issues', $project) }}" class="btn-secondary mt-4">{{ __('Open all issues') }}<x-icon name="arrow-right" class="h-5 w-5" /></a>
        </x-crawls.panel>

        {{-- 4. Keyword overview --}}
        <x-crawls.panel tone="warning" icon="search" :title="__('4. Keyword Overview')" :subtitle="__('How many keywords rank, how they are moving, and the best quick wins.')">
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Ranking') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-ink" x-text="num(data.keywords.ranking)"></dd></div>
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Top 3 / 10 / 20') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-ink" x-text="data.keywords.top3 + ' / ' + data.keywords.top10 + ' / ' + data.keywords.top20"></dd></div>
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Improving') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-success" x-text="'▲ ' + data.keywords.improving"></dd></div>
                <div class="rounded-xl border border-line bg-surface p-3"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Declining') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-danger" x-text="'▼ ' + data.keywords.declining"></dd></div>
            </dl>
            <div class="mt-4" x-show="data.keywords.ranking > 0"><x-google.chart :label="__('Keywords by ranking position')" height="h-44" config="keywordChart" /></div>
            <p class="mt-4 text-sm text-muted" x-show="data.keywords.ranking === 0">{{ __('No ranking keywords yet. They appear after the first Search Console sync.') }}</p>
            <h3 class="mb-2 mt-4 text-sm font-semibold text-ink">{{ __('Top quick wins') }}</h3>
            <p class="text-sm text-muted" x-show="data.keywords.quick_wins.length === 0">{{ __('No quick wins right now.') }}</p>
            <div class="table-scroll rounded-xl border border-line" x-show="data.keywords.quick_wins.length">
                <table class="w-full text-sm"><caption class="sr-only">{{ __('Keywords close to page one with a low click-through rate') }}</caption>
                    <thead class="table-head"><tr><th scope="col" class="px-3 py-2">{{ __('Keyword') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Position') }}</th><th scope="col" class="hidden px-3 py-2 text-right sm:table-cell">{{ __('Impressions') }}</th><th scope="col" class="px-3 py-2 text-right">{{ __('Est. extra clicks') }}</th></tr></thead>
                    <tbody><template x-for="(q, n) in data.keywords.quick_wins" :key="n"><tr class="table-row"><td class="px-3 py-2"><span class="block break-words font-medium text-ink" x-text="q.keyword"></span><span class="block break-all text-xs text-muted" x-text="q.page"></span></td><td class="px-3 py-2 text-right tabular-nums" x-text="q.position.toFixed(1)"></td><td class="hidden px-3 py-2 text-right tabular-nums sm:table-cell" x-text="num(q.impressions)"></td><td class="px-3 py-2 text-right font-semibold tabular-nums text-success" x-text="'+' + q.gain"></td></tr></template></tbody></table>
            </div>
            <a href="{{ route('keywords.index', $project) }}" class="btn-secondary mt-4">{{ __('Open Keywords') }}<x-icon name="arrow-right" class="h-5 w-5" /></a>
        </x-crawls.panel>
    </div>

    {{-- 5. Recent activity --}}
    <x-crawls.panel tone="neutral" icon="bell" :title="__('5. Recent Activity')" :subtitle="__('Completed actions, the latest crawl, sync and alerts.')">
        <p class="text-sm text-muted" x-show="data.activity.length === 0">{{ __('Nothing has happened in this project yet.') }}</p>
        <ul class="divide-y divide-line">
            <template x-for="(a, i) in data.activity" :key="i">
                <li class="flex items-start gap-3 py-3"><span class="tint-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" :style="'--tone: var(--color-' + actTone(a.type) + ')'"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg></span>
                    <div class="min-w-0 flex-1"><p class="break-words text-sm text-ink" x-text="a.text"></p><p class="text-xs text-muted" x-text="when(a.at)"></p></div>
                    <span class="badge badge-neutral hidden sm:inline-flex" x-text="actLabel(a.type)"></span></li>
            </template>
        </ul>
    </x-crawls.panel>
</div>
