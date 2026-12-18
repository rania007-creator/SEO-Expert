{{-- Usage, limits and privacy. --}}
<div class="space-y-6">
    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="info" icon="chart" :title="__('Daily AI Usage')" :subtitle="__('Requests used today against the daily limit of this project.')">
            <div class="flex items-end justify-between gap-3"><p class="text-3xl font-bold tabular-nums text-ink"><span x-text="used"></span> <span class="text-base font-medium text-muted">/ <span x-text="data.meta.limit"></span></span></p>
                <span class="badge" :class="limitReached ? 'badge-danger' : usedPct >= 80 ? 'badge-warning' : 'badge-success'" x-text="limitReached ? @js(__('Limit reached')) : usedPct + '% ' + @js(__('used'))"></span></div>
            <div class="mt-3 h-3 overflow-hidden rounded-full bg-canvas" role="progressbar" :aria-valuenow="usedPct" aria-valuemin="0" aria-valuemax="100" :aria-label="@js(__('AI requests used'))"><div class="h-full rounded-full" :class="limitReached ? 'bg-danger' : usedPct >= 80 ? 'bg-warning' : 'bg-action'" :style="'width:' + usedPct + '%'"></div></div>
            <p class="mt-2 text-xs text-muted">{{ __('Resets on') }} <span x-text="fmtDate(data.meta.resets)"></span>. {{ __('When the limit is reached, rule-based advice keeps working.') }}</p>
            <ul class="mt-4 space-y-3">
                <template x-for="f in featureRows" :key="f.label">
                    <li><div class="flex items-center justify-between text-sm"><span class="text-ink" x-text="f.label"></span><span class="tabular-nums text-muted" x-text="f.count"></span></div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-canvas" role="presentation"><div class="h-full rounded-full bg-action" :style="'width:' + f.pct + '%'"></div></div></li>
                </template>
            </ul>
        </x-crawls.panel>
        <x-crawls.panel tone="warning" icon="chart" :title="__('Requests per Week')" :subtitle="__('Recent AI activity for this project.')">
            <x-google.chart :label="__('AI requests per week')" config="usageChart" />
        </x-crawls.panel>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="neutral" icon="cog" :title="__('AI Provider')" :subtitle="__('Set by the platform administrator. Project members cannot change it.')">
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Provider') }}</dt><dd class="mt-1 font-medium text-ink"><span x-text="data.meta.provider"></span><span class="block text-xs text-muted" x-show="data.meta.model" x-text="data.meta.model"></span></dd></div>
                <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Status') }}</dt><dd class="mt-1"><span class="badge" :class="aiOff ? 'badge-danger' : 'badge-success'" x-text="!data.meta.ai_configured ? @js(__('Not configured')) : aiOff ? @js(__('Switched off')) : @js(__('Available'))"></span></dd></div>
                <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Rule-based advice') }}</dt><dd class="mt-1 font-medium tabular-nums text-ink" x-text="data.meta.fallback_count"></dd></div>
                <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Last run') }}</dt><dd class="mt-1 font-medium text-ink" x-text="data.meta.last_run ? fmtDate(data.meta.last_run) : @js(__('Never'))"></dd></div>
            </dl>
            <p class="mt-3 text-xs text-muted">{{ __('Rule-based advice is used when the AI is unavailable, over its limit, or returns an answer that fails validation.') }} <span x-show="data.usage.failed_30d > 0"><span x-text="data.usage.failed_30d"></span> {{ __('requests failed or were rejected in the last 30 days.') }}</span></p>
        </x-crawls.panel>
        <x-crawls.panel tone="success" icon="shield-check" :title="__('What Is Sent to the AI')" :subtitle="__('Only when an AI provider is configured. Suggestions are never applied without your approval.')">
            <ul class="space-y-2 text-sm text-ink">
                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-success" />{{ __('Page URLs, titles, headings and word counts from your crawl, and only for this project') }}</li>
                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-success" />{{ __('Keyword, ranking and competitor summaries already shown in this app') }}</li>
                <li class="flex gap-2"><x-icon name="x" class="mt-0.5 h-4 w-4 shrink-0 text-danger" />{{ __('Never: passwords, access tokens, API keys or team member details') }}</li>
                <li class="flex gap-2"><x-icon name="x" class="mt-0.5 h-4 w-4 shrink-0 text-danger" />{{ __('Never: anything is changed on your website without your approval') }}</li>
            </ul>
        </x-crawls.panel>
    </div>
</div>
