{{-- Overview (M7.7): comparison cards, charts, side-by-side table and top gaps. --}}
<div class="space-y-6">
    <dl class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <template x-for="k in kpis" :key="k.key">
            <div class="accent-card flex min-h-[7rem] items-start justify-between gap-2 p-4 pl-6" :style="'--tone: var(--color-' + k.tone + ')'">
                <div class="min-w-0 flex-1"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="k.label"></dt>
                    <dd class="mt-2 text-2xl font-bold leading-snug text-ink tabular-nums" x-text="k.value"></dd>
                    <p class="mt-1.5 text-xs text-muted" x-text="k.hint"></p></div>
                <span class="tint-icon hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex"><x-icon name="chart" class="h-5 w-5" /></span>
            </div>
        </template>
    </dl>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="info" icon="chart" :title="__('Ranking Keywords: You vs Competitors')" :subtitle="__('Your figure comes from Search Console; a competitor appears when your keyword-data provider has reported its keywords.')">
            <x-google.chart :label="__('Ranking keywords per site')" config="compChart" />
        </x-crawls.panel>
        <x-crawls.panel tone="warning" icon="chart" :title="__('Keyword Gaps per Competitor')" :subtitle="__('Keywords a competitor ranks for where you have no meaningful ranking.')">
            <x-google.chart :label="__('Keyword gaps per competitor')" config="gapChart" />
        </x-crawls.panel>
    </div>

    <x-crawls.panel tone="neutral" icon="table" :title="__('Side-by-Side Comparison')" :subtitle="__('You and every competitor that is switched on. Disabled competitors are left out.')">
        <div class="table-scroll -mx-5 border-t border-line sm:mx-0 sm:rounded-xl sm:border">
            <table class="w-full min-w-[46rem] text-sm">
                <thead class="table-head"><tr><th scope="col" class="px-4 py-3 text-left">{{ __('Site') }}</th><th scope="col" class="px-4 py-3 text-right">{{ __('Pages crawled') }}</th><th scope="col" class="px-4 py-3 text-right">{{ __('Ranking keywords') }}</th><th scope="col" class="px-4 py-3 text-right">{{ __('Shared keywords') }}</th><th scope="col" class="px-4 py-3 text-right">{{ __('Keyword gaps') }}</th><th scope="col" class="px-4 py-3 text-right">{{ __('Avg. position') }}</th></tr></thead>
                <tbody>
                    <tr class="table-row bg-canvas"><td class="px-4 py-3 font-semibold text-ink"><span x-text="data.project.domain"></span> <span class="badge badge-info ml-1">{{ __('You') }}</span></td>
                        <td class="px-4 py-3 text-right tabular-nums" x-text="data.meta.our_pages"></td><td class="px-4 py-3 text-right tabular-nums" x-text="nf(data.meta.our_ranking_keywords)"></td><td class="px-4 py-3 text-right text-muted">—</td><td class="px-4 py-3 text-right text-muted">—</td><td class="px-4 py-3 text-right tabular-nums" x-text="data.meta.our_avg_position.toFixed(1)"></td></tr>
                    <template x-for="c in activeComps" :key="c.id">
                        <tr class="table-row cursor-pointer transition hover:bg-canvas" @click="openComp(c.id)">
                            <td class="px-4 py-3 font-medium text-ink"><span x-text="c.name"></span> <span class="block text-xs font-normal text-muted" x-text="c.domain"></span></td>
                            <td class="px-4 py-3 text-right tabular-nums" x-text="c.pages_found"></td><td class="px-4 py-3 text-right tabular-nums" x-text="nf(c.keywords_found)"></td>
                            <td class="px-4 py-3 text-right tabular-nums" x-text="nf(c.shared_keywords)"></td><td class="px-4 py-3 text-right tabular-nums font-semibold text-ink" x-text="gapCount(c.id)"></td>
                            <td class="px-4 py-3 text-right tabular-nums" x-text="c.avg_position === null ? '—' : c.avg_position.toFixed(1)"></td></tr>
                    </template>
                    <tr class="table-row" x-show="activeComps.length === 0"><td colspan="6" class="px-5 py-8 text-center text-muted">{{ __('Every competitor is switched off. Turn one on in the Competitors tab.') }}</td></tr>
                </tbody>
            </table>
        </div>
    </x-crawls.panel>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Top Keyword Gaps')" :subtitle="__('Highest priority open gaps.')">
            <ul class="space-y-2">
                <template x-for="g in topKg" :key="g.id">
                    <li><button type="button" @click="tab = 'keywords'; q = g.keyword; kPage = 1" class="flex w-full items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-2.5 text-left transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                        <span class="min-w-0 break-words font-medium text-ink" x-text="g.keyword"></span>
                        <span class="flex shrink-0 items-center gap-2"><span class="text-xs text-muted" x-text="hits(g).length + ' ' + @js(__('competitors'))"></span><span class="badge" :class="prioTone(g.score)" x-text="g.score"></span></span></button></li>
                </template>
                <li class="py-4 text-center text-muted" x-show="topKg.length === 0">{{ __('No open keyword gaps.') }}</li>
            </ul>
        </x-crawls.panel>
        <x-crawls.panel tone="success" icon="document" :title="__('Content Opportunities by Type')" :subtitle="__('What the open content gaps ask you to do.')">
            <ul class="space-y-3">
                <template x-for="a in actionBreakdown" :key="a.key">
                    <li><div class="flex items-center justify-between text-sm"><span class="text-ink" x-text="a.label"></span><span class="tabular-nums text-muted" x-text="a.count"></span></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-canvas" role="presentation"><div class="h-full rounded-full bg-action" :style="'width:' + a.pct + '%'"></div></div></li>
                </template>
            </ul>
            <button type="button" class="btn-secondary mt-4" @click="tab = 'content'">{{ __('See all content gaps') }}<x-icon name="arrow-right" class="h-5 w-5" /></button>
        </x-crawls.panel>
    </div>
</div>
