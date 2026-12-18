{{-- Overview: KPIs, charts, quick wins and where the advice came from. Sample data only. --}}
<div class="space-y-6">
    <template x-if="empty">
        <x-crawls.panel tone="info" icon="check-circle" :title="__('No recommendations generated yet')" :subtitle="__('Recommendations turn your audit, on-page, keyword and competitor findings into clear next steps. Generate the first set to see them here.')">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-primary" :disabled="!canManage || aiOff || limitReached" @click="notWired(@js(__('Generate recommendations')), @js(__('Generating recommendations runs the AI pipeline on the Module 8 backend, which has not been built.')))"><x-icon name="plus" class="h-5 w-5" />{{ __('Generate recommendations') }}</button>
                <x-google.not-wired :what="__('Needs the Module 8 backend')" />
            </div>
            <p class="mt-3 text-sm text-muted" x-show="!canManage">{{ __('Only owners and SEO managers can generate recommendations.') }}</p>
        </x-crawls.panel>
    </template>

    <dl class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <template x-for="k in kpis" :key="k.label">
            <div class="accent-card flex min-h-[7rem] items-start justify-between gap-2 p-4 pl-6" :style="'--tone: var(--color-' + k.tone + ')'">
                <div class="min-w-0 flex-1"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="k.label"></dt>
                    <dd class="mt-2 text-2xl font-bold leading-snug text-ink tabular-nums" x-text="k.value"></dd>
                    <p class="mt-1.5 text-xs text-muted" x-text="k.hint"></p></div>
                <span class="tint-icon hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex"><x-icon name="chart" class="h-5 w-5" /></span>
            </div>
        </template>
    </dl>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="info" icon="chart" :title="__('Recommendations by Category')" :subtitle="__('Dismissed advice is left out (sample figures).')">
            <x-google.chart :label="__('Recommendations by category')" config="catChart" />
        </x-crawls.panel>
        <x-crawls.panel tone="warning" icon="chart" :title="__('Recommendations by Priority')" :subtitle="__('How urgent the open and finished advice is.')">
            <x-google.chart :label="__('Recommendations by priority')" config="prioChart" />
        </x-crawls.panel>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="success" icon="check-circle" :title="__('Quick Wins')" :subtitle="__('Low effort, real impact. Start here.')">
            <ul class="space-y-2">
                <template x-for="r in quickWins" :key="r.id">
                    <li><button type="button" @click="recId = r.id" class="flex w-full items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-2.5 text-left transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                        <span class="min-w-0 break-words font-medium text-ink" x-text="r.title"></span>
                        <span class="flex shrink-0 items-center gap-2"><span class="badge" :class="prioTone(r.priority)" x-text="label('priorities', r.priority)"></span></span></button></li>
                </template>
                <li class="py-4 text-center text-muted" x-show="quickWins.length === 0">{{ __('No quick wins right now.') }}</li>
            </ul>
            <button type="button" class="btn-secondary mt-4" @click="tab = 'recs'">{{ __('See all recommendations') }}<x-icon name="arrow-right" class="h-5 w-5" /></button>
        </x-crawls.panel>
        <x-crawls.panel tone="neutral" icon="document" :title="__('Where the Advice Comes From')" :subtitle="__('Each recommendation is built from evidence in another module.')">
            <ul class="space-y-3">
                <template x-for="s in sourceRows" :key="s.key">
                    <li><div class="flex items-center justify-between text-sm"><span class="text-ink" x-text="s.label"></span><span class="tabular-nums text-muted" x-text="s.count"></span></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-canvas" role="presentation"><div class="h-full rounded-full bg-action" :style="'width:' + s.pct + '%'"></div></div></li>
                </template>
            </ul>
            <p class="mt-4 text-xs text-muted"><span x-text="aiShare"></span>% {{ __('of the advice was written by the AI model; the rest uses rule-based templates (also used when the AI is unavailable).') }}</p>
        </x-crawls.panel>
    </div>
</div>
