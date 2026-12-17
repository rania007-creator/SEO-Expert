{{-- Keyword gaps (M7.5/M7.7): keywords a competitor ranks for and we do not. Search, filters, sort, pagination, plan/dismiss. --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 basis-full flex-1 sm:basis-auto sm:max-w-sm"><label for="kq" class="sr-only">{{ __('Search keyword gaps') }}</label><x-text-input id="kq" icon="search" x-model="q" @input="kPage = 1" :placeholder="__('Search keyword')" class="w-full" /></div>
            <button type="button" class="btn-secondary" @click="exportCsv('keyword-gaps')"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</button>
        </div>
        <div class="rounded-xl border border-line bg-canvas p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Filters') }}<span class="badge badge-info normal-case tracking-normal" x-show="kFilterCount > 0" x-text="kFilterCount + ' ' + @js(__('active'))"></span></p>
                <button type="button" class="btn-secondary" :disabled="!kFiltersActive" @click="resetFilters('k')"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset filters') }}</button></div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
            <div><label for="kf-intent" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Intent') }}</label>
                <select id="kf-intent" class="input" x-model="fIntent" @change="kPage = 1"><option value="">{{ __('All intents') }}</option><template x-for="(l, k) in data.intents" :key="k"><option :value="k" x-text="l"></option></template></select></div>
            <div><label for="kf-prio" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Priority') }}</label>
                <select id="kf-prio" class="input" x-model="fPrio" @change="kPage = 1"><option value="">{{ __('Any priority') }}</option><option value="high">{{ __('High') }}</option><option value="medium">{{ __('Medium') }}</option><option value="low">{{ __('Low') }}</option></select></div>
            <div><label for="kf-comp" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Competitor') }}</label>
                <select id="kf-comp" class="input" x-model.number="fComp" @change="kPage = 1"><option value="0">{{ __('All competitors') }}</option><template x-for="c in activeComps" :key="c.id"><option :value="c.id" x-text="c.name"></option></template></select></div>
            <div><label for="kf-cluster" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Topic cluster') }}</label>
                <select id="kf-cluster" class="input" x-model="fCluster" @change="kPage = 1"><option value="">{{ __('All clusters') }}</option><template x-for="c in data.clusters" :key="c.key"><option :value="c.key" x-text="c.name"></option></template></select></div>
            <div><label for="kf-status" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Status') }}</label>
                <select id="kf-status" class="input" x-model="fStatus" @change="kPage = 1; cPage = 1"><option value="active">{{ __('Open and planned') }}</option><option value="open">{{ __('Open') }}</option><option value="planned">{{ __('Planned') }}</option><option value="dismissed">{{ __('Dismissed') }}</option><option value="all">{{ __('All') }}</option></select></div>
            <div><label for="kf-per" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Rows per page') }}</label>
                <select id="kf-per" class="input" x-model.number="per" @change="kPage = 1; cPage = 1"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select></div>
        </div></div>
        <p class="flex flex-wrap items-center gap-3 text-xs text-muted" x-show="!hasProvider"><x-icon name="exclamation" class="h-4 w-4 shrink-0" />{{ __('Search volume and difficulty are not available: no keyword-data provider is connected. Nothing is estimated.') }}</p>
    </div>

    <div class="table-scroll overflow-y-hidden border-t border-line">
        <table class="w-full text-sm">
            <thead class="table-head"><tr>
                @foreach ([['keyword', __('Keyword'), 'left'], ['intent', __('Intent'), 'left'], ['volume', __('Volume'), 'right', 'p'], ['difficulty', __('Difficulty'), 'right', 'p'], ['ours', __('Your position'), 'right'], ['cov', __('Competitors'), 'left'], ['score', __('Priority'), 'right']] as $col)
                    <th scope="col" class="px-3 py-3.5 text-{{ $col[2] }} {{ ['keyword' => 'min-w-[11rem]', 'intent' => 'min-w-[7.5rem]', 'volume' => 'min-w-[5rem]', 'difficulty' => 'min-w-[6rem]', 'ours' => 'min-w-[6rem]', 'cov' => 'min-w-[10rem]', 'score' => 'min-w-[7rem]'][$col[0]] }}" :aria-sort="aria('k', '{{ $col[0] }}')" @if (($col[3] ?? null) === 'p') x-show="hasProvider" @endif>
                        <button type="button" class="hover:text-ink" @click="sortBy('k', '{{ $col[0] }}')">{{ $col[1] }}<span aria-hidden="true" x-text="arrow('k', '{{ $col[0] }}')"></span></button></th>
                @endforeach
                <th scope="col" class="w-14 min-w-[3.75rem] px-2 py-3.5 text-center"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody>
                <template x-for="g in kPageRows" :key="g.id">
                    <tr class="table-row align-middle transition hover:bg-canvas" :class="g.status === 'dismissed' ? 'opacity-60' : ''">
                        <td class="max-w-xs px-3 py-3"><span class="break-words font-medium text-ink" x-text="g.keyword"></span>
                            <span class="mt-1 flex flex-wrap gap-1.5"><span class="badge badge-info" x-show="g.status === 'planned'">{{ __('Planned') }}</span><span class="badge badge-neutral" x-show="g.status === 'dismissed'">{{ __('Dismissed') }}</span><span class="rounded-md border border-line px-1.5 py-0.5 text-xs text-muted" x-text="clusterName(g.cluster)"></span></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="'badge-' + intentTone[g.intent]" x-text="data.intents[g.intent]"></span></td>
                        <td class="px-3 py-3 text-right tabular-nums text-ink" x-show="hasProvider" x-text="nf(g.volume)"></td>
                        <td class="px-3 py-3 text-right tabular-nums text-ink" x-show="hasProvider" x-text="g.difficulty === null ? '—' : g.difficulty"></td>
                        <td class="px-3 py-3 text-right tabular-nums text-ink" x-text="g.our_position === null ? @js(__('Not ranking')) : g.our_position"></td>
                        <td class="px-3 py-3"><span class="flex flex-wrap gap-1.5"><template x-for="h in hits(g)" :key="h.id"><span class="rounded-md border border-line px-1.5 py-0.5 text-xs text-ink"><span x-text="compName(h.id)"></span> <span class="font-semibold tabular-nums" x-text="'#' + h.position"></span></span></template></span></td>
                        <td class="px-3 py-3 text-right"><span class="badge whitespace-nowrap" :class="prioTone(g.score)" x-text="prio(g.score) + ' · ' + g.score"></span></td>
                        <td class="w-14 px-2 py-3 text-center"><button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-surface text-muted transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-haspopup="menu" :aria-expanded="(menu.open && menu.kind === 'kg' && menu.id === g.id) ? 'true' : 'false'" :aria-label="@js(__('Actions for')) + ' ' + g.keyword" @click.stop="openMenu($event, 'kg', g.id)"><x-icon name="dots" class="h-5 w-5" /></button></td>
                    </tr>
                </template>
                <tr class="table-row" x-show="kRows.length === 0"><td colspan="8" class="px-5 py-10 text-center text-muted"><span x-show="!hasProvider && kg.length === 0">{{ __('Keyword gaps compare the keywords competitors rank for with yours, and that ranking data comes from a keyword-data provider (Semrush or Ahrefs). None is connected, so nothing is guessed.') }} <a href="{{ route('keywords.index', $project) }}" class="font-semibold text-action hover:underline">{{ __('Connect a provider') }}</a></span><span x-show="hasProvider || kg.length > 0">{{ __('No keyword gaps match these filters.') }}</span>
                    <button x-show="hasProvider || kg.length > 0" type="button" class="ml-2 font-semibold text-action hover:underline" @click="clearFilters()">{{ __('Clear filters') }}</button></td></tr>
            </tbody>
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
        <span><span x-text="kRows.length"></span> {{ __('gaps') }} · {{ __('page') }} <span x-text="Math.min(kPage, kPages)"></span> / <span x-text="kPages"></span></span>
        <span class="flex gap-2"><button type="button" class="btn-secondary" :disabled="kPage <= 1" @click="kPage--">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="kPage >= kPages" @click="kPage++">{{ __('Next') }}</button></span>
    </div>
</div>
