{{-- Topic clusters (M7.6): gaps grouped by shared topic with a pillar suggestion. Built in the browser from the sample gaps. --}}
<div class="space-y-4">
    <p class="text-sm text-muted">{{ __('Related gaps are grouped so you can plan one pillar page and its supporting articles together.') }}</p>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <template x-for="cl in clusterCards" :key="cl.key">
            <article class="card flex flex-col gap-3 p-5">
                <div class="flex items-start justify-between gap-2"><h3 class="font-semibold text-ink" x-text="cl.name"></h3><span class="badge" :class="prioTone(cl.avg)" x-text="@js(__('Avg.')) + ' ' + cl.avg"></span></div>
                <p class="text-sm text-muted"><span class="font-medium text-ink">{{ __('Suggested pillar page') }}:</span> <span x-text="cl.pillar"></span></p>
                <div class="flex flex-wrap gap-1.5"><template x-for="t in cl.terms" :key="t"><span class="rounded-md border border-line px-1.5 py-0.5 text-xs text-muted" x-text="t"></span></template></div>
                <dl class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl border border-line p-2"><dt class="text-[11px] uppercase tracking-wider text-muted">{{ __('Content') }}</dt><dd class="text-lg font-bold tabular-nums text-ink" x-text="cl.content.length"></dd></div>
                    <div class="rounded-xl border border-line p-2"><dt class="text-[11px] uppercase tracking-wider text-muted">{{ __('Keywords') }}</dt><dd class="text-lg font-bold tabular-nums text-ink" x-text="cl.keywords"></dd></div>
                    <div class="rounded-xl border border-line p-2"><dt class="text-[11px] uppercase tracking-wider text-muted">{{ __('Planned') }}</dt><dd class="text-lg font-bold tabular-nums text-ink" x-text="cl.planned"></dd></div>
                </dl>
                <ul class="space-y-1 text-sm"><template x-for="g in cl.content.slice(0, 4)" :key="g.id"><li class="flex items-center justify-between gap-2"><button type="button" class="min-w-0 break-words text-left text-ink hover:text-action" @click="openGap(g.id)" x-text="g.topic"></button><span class="text-xs tabular-nums text-muted" x-text="g.score"></span></li></template></ul>
                <div class="mt-auto flex flex-wrap gap-2 pt-1"><button type="button" class="btn-secondary" @click="fCluster = cl.key; fStatus = 'active'; cPage = 1; tab = 'content'">{{ __('View content gaps') }}</button>
                    <button type="button" class="btn-secondary" @click="fCluster = cl.key; fStatus = 'active'; kPage = 1; tab = 'keywords'">{{ __('View keywords') }}</button></div>
            </article>
        </template>
    </div>
    <div class="card px-6 py-10 text-center text-muted" x-show="clusterCards.length === 0">{{ __('No open gaps to group. Dismissed gaps and switched-off competitors are left out.') }}</div>
</div>
