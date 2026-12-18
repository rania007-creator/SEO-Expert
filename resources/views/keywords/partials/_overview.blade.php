{{-- Keyword overview (M6.8): KPI cards, distribution, trend, movers, top opportunities. Data comes from GET keywords/overview. --}}
<div class="space-y-6" x-show="all.length > 0">
    @include('keywords.partials._controls')

    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <template x-for="k in kpis" :key="k.key">
            <div class="accent-card flex min-h-[7rem] items-start justify-between gap-2 p-4 pl-6" :style="'--tone: var(--color-' + k.tone + ')'">
                <div class="min-w-0 flex-1"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="k.label"></dt>
                    <dd class="mt-2 text-2xl font-bold leading-snug text-ink tabular-nums" x-text="nf(k.value)"></dd>
                    <p class="mt-1.5 text-xs text-muted" x-text="k.hint"></p></div>
                <span class="tint-icon hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex"><x-icon name="chart" class="h-5 w-5" /></span>
            </div>
        </template>
    </dl>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="info" icon="chart" :title="__('Clicks and Average Position')" :subtitle="__('Daily clicks and average position of every keyword that ranks.')">
            <x-google.chart :label="__('Daily clicks and average position')" config="trendChart" />
        </x-crawls.panel>
        <x-crawls.panel tone="success" icon="chart" :title="__('Where Keywords Rank')" :subtitle="__('How many keywords sit in each position range.')">
            <x-google.chart :label="__('Keywords per position range')" config="distChart" />
        </x-crawls.panel>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="success" icon="arrow-right" :title="__('Biggest Improvements')" :subtitle="__('Keywords that moved up the most against the previous 28 days.')">
            <ul class="space-y-2">
                <template x-for="k in movers.up" :key="k.id">
                    <li><button type="button" @click="open(k.id)" class="flex w-full items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-2.5 text-left transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                        <span class="min-w-0 break-words font-medium text-ink" x-text="k.query"></span>
                        <span class="flex shrink-0 items-center gap-2 text-muted tabular-nums"><span x-text="pos(k.prev_position) + ' → ' + pos(k.position)"></span><span class="badge badge-success" x-text="'▲ ' + dPos(k).toFixed(1)"></span></span></button></li>
                </template>
                <li class="py-4 text-center text-muted" x-show="movers.up.length === 0">{{ __('No keyword improved.') }}</li>
            </ul>
        </x-crawls.panel>
        <x-crawls.panel tone="danger" icon="exclamation" :title="__('Biggest Drops')" :subtitle="__('Keywords that lost the most positions. Check these first.')">
            <ul class="space-y-2">
                <template x-for="k in movers.down" :key="k.id">
                    <li><button type="button" @click="open(k.id)" class="flex w-full items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-2.5 text-left transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                        <span class="min-w-0 break-words font-medium text-ink" x-text="k.query"></span>
                        <span class="flex shrink-0 items-center gap-2 text-muted tabular-nums"><span x-text="pos(k.prev_position) + ' → ' + pos(k.position)"></span><span class="badge badge-danger" x-text="'▼ ' + Math.abs(dPos(k)).toFixed(1)"></span></span></button></li>
                </template>
                <li class="py-4 text-center text-muted" x-show="movers.down.length === 0">{{ __('No keyword dropped.') }}</li>
            </ul>
        </x-crawls.panel>
    </div>

    <x-crawls.panel tone="warning" icon="exclamation" :title="__('Top Opportunities')" :subtitle="__('The highest-scoring ideas across all types.')">
        <ul class="space-y-2">
            <li class="py-4 text-center text-muted" x-show="topOpps.length === 0">{{ __('No opportunities detected yet.') }}</li>
            <template x-for="o in topOpps" :key="o.id">
                <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-surface px-4 py-2.5">
                    <span class="min-w-0 flex-1"><span class="break-words font-medium text-ink" x-text="o.query"></span> <span class="badge ml-1" :class="'badge-' + typeTone[o.type]" x-text="label(o.type)"></span></span>
                    <span class="flex items-center gap-3 text-muted tabular-nums"><span x-text="'+' + nf(o.gain) + ' {{ __('clicks') }}'"></span><span class="badge" :class="o.priority === 'high' ? 'badge-danger' : o.priority === 'medium' ? 'badge-warning' : 'badge-neutral'" x-text="o.score"></span></span>
                </li>
            </template>
        </ul>
        <button type="button" class="btn-secondary mt-4" @click="tab = 'opportunities'">{{ __('See all opportunities') }}<x-icon name="arrow-right" class="h-5 w-5" /></button>
    </x-crawls.panel>
</div>
