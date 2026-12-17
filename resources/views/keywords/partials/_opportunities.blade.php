{{-- Opportunities (M6.8): tabs per type, estimated gain, evidence, score, priority. Filtered and paged on the server (GET keywords/opportunities). --}}
<div class="space-y-6" x-show="all.length > 0">
    <div class="flex flex-wrap gap-2" role="tablist" aria-label="{{ __('Opportunity type') }}">
        <template x-for="t in ['all', 'quick_win', 'low_ctr', 'declining', 'rising', 'cannibalization']" :key="t">
            <button type="button" role="tab" @click="oppTab = t; oppPage = 1; oppOpen = null" :aria-selected="oppTab === t" class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                    :class="oppTab === t ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'"><span x-text="t === 'all' ? @js(__('All')) : label(t)"></span><span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="oppCount(t)"></span></button>
        </template>
    </div>

    <x-crawls.panel tone="info" icon="exclamation" :title="__('What these mean')" :subtitle="__('Scores combine impact, confidence and ease. Estimated gain is extra clicks per 28 days if the idea works.')">
        <p class="text-muted" x-show="oppTab === 'all'">{{ __('Quick wins sit at positions :a to :b with enough impressions. Low CTR means the page is shown but rarely clicked. Declining and rising compare with the previous 28 days. Cannibalization is only flagged as potential when two of your URLs split the same query.', ['a' => config('seo.keywords.quick_win_min_position'), 'b' => config('seo.keywords.quick_win_max_position')]) }}</p>
        <p class="text-muted" x-show="oppTab === 'quick_win'">{{ __('Keywords at positions :a to :b with at least :n impressions in 28 days: a small push can move them onto page one.', ['a' => config('seo.keywords.quick_win_min_position'), 'b' => config('seo.keywords.quick_win_max_position'), 'n' => number_format((int) config('seo.keywords.min_impressions'))]) }}</p>
        <p class="text-muted" x-show="oppTab === 'low_ctr'">{{ __('Pages on page one that are shown often but clicked less than :p% of the benchmark rate for their position (a tunable assumption, not measured data). Better titles and descriptions usually help.', ['p' => (int) round(config('seo.keywords.low_ctr_ratio') * 100)]) }}</p>
        <p class="text-muted" x-show="oppTab === 'declining'">{{ __('Clicks or the average position got worse by at least :p% against the previous 28 days.', ['p' => config('seo.keywords.decline_pct')]) }}</p>
        <p class="text-muted" x-show="oppTab === 'rising'">{{ __('Impressions grew by at least :p%: demand is increasing.', ['p' => config('seo.keywords.rising_pct')]) }}</p>
        <p class="text-muted" x-show="oppTab === 'cannibalization'">{{ __('Two of your URLs rank for the same query and neither clearly wins. This is a potential problem, not a confirmed one.') }}</p>
    </x-crawls.panel>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-end gap-3 p-5">
            <div class="min-w-0 flex-1 sm:max-w-sm"><label for="oq" class="sr-only">{{ __('Search opportunities') }}</label><x-text-input id="oq" icon="search" x-model="oppQ" @input="oppPage = 1" :placeholder="__('Search keyword or URL')" class="w-full" /></div>
            <div><label for="o-pr" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Priority') }}</label>
                <select id="o-pr" class="input" x-model="oppPriority" @change="oppPage = 1"><option value="">{{ __('Any priority') }}</option><option value="high">{{ __('High') }}</option><option value="medium">{{ __('Medium') }}</option><option value="low">{{ __('Low') }}</option></select></div>
            <div><label for="o-sort" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Sort by') }}</label>
                <select id="o-sort" class="input" x-model="oppSort"><option value="score">{{ __('Score') }}</option><option value="gain">{{ __('Estimated gain') }}</option></select></div>
            <p class="ml-auto text-sm text-muted"><span class="font-semibold text-ink tabular-nums" x-text="oppFound"></span> {{ __('opportunities') }} · <span class="font-semibold text-ink tabular-nums" x-text="'+' + nf(oppGain)"></span> {{ __('estimated clicks') }}</p>
        </div>
        <ul class="divide-y divide-line border-t border-line">
            <template x-for="o in oppRows" :key="o.id">
                <li class="px-5 py-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2"><span class="break-words font-semibold text-ink" x-text="o.query"></span><span class="badge" :class="'badge-' + typeTone[o.type]" x-text="label(o.type)"></span>
                                <span class="badge" :class="o.priority === 'high' ? 'badge-danger' : o.priority === 'medium' ? 'badge-warning' : 'badge-neutral'" x-text="({high: @js(__('High')), medium: @js(__('Medium')), low: @js(__('Low'))})[o.priority]"></span></div>
                            <p class="mt-1 break-all text-xs text-muted" x-text="o.url.replace('https://', '')"></p>
                        </div>
                        <dl class="flex shrink-0 items-center gap-5 text-right">
                            <div><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Est. gain') }}</dt><dd class="text-lg font-bold text-ink tabular-nums" x-text="'+' + nf(o.gain)"></dd></div>
                            <div><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Score') }}</dt><dd class="text-lg font-bold tabular-nums" :class="o.priority === 'high' ? 'text-danger' : o.priority === 'medium' ? 'text-warning' : 'text-muted'" x-text="o.score"></dd></div>
                        </dl>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" class="btn-secondary" @click="oppOpen = oppOpen === o.id ? null : o.id" :aria-expanded="oppOpen === o.id"><span x-text="oppOpen === o.id ? @js(__('Hide evidence')) : @js(__('Show evidence'))"></span></button>
                        <button type="button" class="btn-secondary" @click="open(o.keyword_id)">{{ __('Open keyword') }}</button>
                        <span class="flex items-center gap-2" x-show="canManage"><button type="button" class="btn-secondary" @click="notWired(@js(__('Create recommendation')), @js(__('Recommendations are built by Module 8, which has not been built yet. This opportunity is stored with its evidence and score, ready for it.')))">{{ __('Create recommendation') }}</button><x-google.not-wired :what="__('Needs Module 8')" /></span>
                    </div>
                    <div class="mt-3 space-y-2 rounded-xl border border-line bg-canvas p-4 text-sm" x-show="oppOpen === o.id" x-cloak>
                        <p class="text-ink"><span class="font-semibold">{{ __('Evidence') }}:</span> <span x-text="o.evidence"></span></p>
                        <p class="text-muted"><span class="font-semibold text-ink">{{ __('Suggested next step') }}:</span> <span x-text="o.action"></span></p>
                        <ul class="space-y-1" x-show="o.urls"><template x-for="u in (o.urls || [])" :key="u.url"><li class="flex flex-wrap justify-between gap-2 break-all text-xs text-muted"><span x-text="u.url.replace('https://', '')"></span><span class="tabular-nums" x-text="'{{ __('pos') }} ' + pos(u.position) + ' · ' + nf(u.clicks) + ' {{ __('clicks') }} · ' + nf(u.impressions) + ' {{ __('impr.') }}'"></span></li></template></ul>
                    </div>
                </li>
            </template>
            <li class="px-5 py-10 text-center text-muted" x-show="oppRows.length === 0">{{ __('No opportunities match these filters.') }}</li>
        </ul>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
            <span>{{ __('page') }} <span x-text="oppPage"></span> / <span x-text="oppPages"></span></span>
            <span class="flex gap-2"><button type="button" class="btn-secondary" :disabled="oppPage <= 1" @click="oppPage--">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="oppPage >= oppPages" @click="oppPage++">{{ __('Next') }}</button></span>
        </div>
    </div>
</div>
