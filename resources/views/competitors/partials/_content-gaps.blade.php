{{-- Content gaps (M7.5/M7.6/M7.7): competitor topics with no similar page on our site, with suggested page, type and action. --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 basis-full flex-1 sm:basis-auto sm:max-w-sm"><label for="cgq" class="sr-only">{{ __('Search content gaps') }}</label><x-text-input id="cgq" icon="search" x-model="cgq" @input="cPage = 1" :placeholder="__('Search topic or suggested title')" class="w-full" /></div>
            <span class="flex items-center gap-2"><button type="button" class="btn-secondary" @click="notWired(@js(__('Export CSV')), @js(__('The file would contain the content gaps matching your filters.')))"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</button><x-google.not-wired :what="__('CSV export needs the backend')" /></span>
        </div>
        <div class="rounded-xl border border-line bg-canvas p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Filters') }}<span class="badge badge-info normal-case tracking-normal" x-show="cFilterCount > 0" x-text="cFilterCount + ' ' + @js(__('active'))"></span></p>
                <button type="button" class="btn-secondary" :disabled="!cFiltersActive" @click="resetFilters('c')"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset filters') }}</button></div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
            <div><label for="cf-intent" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Intent') }}</label>
                <select id="cf-intent" class="input" x-model="fIntent" @change="cPage = 1"><option value="">{{ __('All intents') }}</option><template x-for="(l, k) in data.intents" :key="k"><option :value="k" x-text="l"></option></template></select></div>
            <div><label for="cf-prio" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Priority') }}</label>
                <select id="cf-prio" class="input" x-model="fPrio" @change="cPage = 1"><option value="">{{ __('Any priority') }}</option><option value="high">{{ __('High') }}</option><option value="medium">{{ __('Medium') }}</option><option value="low">{{ __('Low') }}</option></select></div>
            <div><label for="cf-comp" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Competitor') }}</label>
                <select id="cf-comp" class="input" x-model.number="fComp" @change="cPage = 1"><option value="0">{{ __('All competitors') }}</option><template x-for="c in activeComps" :key="c.id"><option :value="c.id" x-text="c.name"></option></template></select></div>
            <div><label for="cf-type" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Content type') }}</label>
                <select id="cf-type" class="input" x-model="fType" @change="cPage = 1"><option value="">{{ __('All types') }}</option><template x-for="(l, k) in data.content_types" :key="k"><option :value="k" x-text="l"></option></template></select></div>
            <div><label for="cf-action" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Recommended action') }}</label>
                <select id="cf-action" class="input" x-model="fAction" @change="cPage = 1"><option value="">{{ __('All actions') }}</option><template x-for="(l, k) in data.actions" :key="k"><option :value="k" x-text="l"></option></template></select></div>
            <div><label for="cf-status" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Status') }}</label>
                <select id="cf-status" class="input" x-model="fStatus" @change="kPage = 1; cPage = 1"><option value="active">{{ __('Open and planned') }}</option><option value="open">{{ __('Open') }}</option><option value="planned">{{ __('Planned') }}</option><option value="dismissed">{{ __('Dismissed') }}</option><option value="all">{{ __('All') }}</option></select></div>
        </div></div>
        <p class="flex flex-wrap items-center gap-2 text-xs text-muted" x-show="fCluster"><span class="badge badge-info" x-text="@js(__('Cluster')) + ': ' + clusterName(fCluster)"></span><button type="button" class="font-semibold text-action hover:underline" @click="fCluster = ''; cPage = 1; kPage = 1">{{ __('Remove cluster filter') }}</button></p>
        <p class="text-xs text-muted">{{ __('A topic counts as a gap when no page on your site is similar enough (below :t similarity) and competitors cover it.', ['t' => $cp['meta']['gap_similarity_threshold']]) }}</p>
    </div>

    <div class="table-scroll overflow-y-hidden border-t border-line">
        <table class="w-full text-sm">
            <thead class="table-head"><tr>
                @foreach ([['topic', __('Topic'), 'left'], ['intent', __('Intent'), 'left'], ['cov', __('Competitors'), 'left'], ['sim', __('Closest page'), 'left'], ['type', __('Suggested type'), 'left'], ['action', __('Action'), 'left'], ['score', __('Priority'), 'right']] as $col)
                    <th scope="col" class="px-3 py-3.5 text-{{ $col[2] }} {{ ['topic' => 'min-w-[9rem]', 'intent' => 'min-w-[7.5rem]', 'cov' => 'min-w-[8rem]', 'sim' => 'min-w-[7rem]', 'type' => 'min-w-[6.5rem]', 'action' => 'min-w-[7.5rem]', 'score' => 'min-w-[7rem]'][$col[0]] }}" :aria-sort="aria('c', '{{ $col[0] }}')"><button type="button" class="hover:text-ink" @click="sortBy('c', '{{ $col[0] }}')">{{ $col[1] }}<span aria-hidden="true" x-text="arrow('c', '{{ $col[0] }}')"></span></button></th>
                @endforeach
                <th scope="col" class="w-14 min-w-[3.75rem] px-2 py-3.5 text-center"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody>
                <template x-for="g in cPageRows" :key="g.id">
                    <tr class="table-row align-middle transition hover:bg-canvas" :class="g.status === 'dismissed' ? 'opacity-60' : ''">
                        <td class="max-w-xs px-3 py-3"><button type="button" class="text-left font-medium text-ink hover:text-action focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="openGap(g.id)"><span class="break-words" x-text="g.topic"></span></button>
                            <span class="mt-1 flex flex-wrap gap-1.5"><span class="badge badge-info" x-show="g.status === 'planned'">{{ __('Planned') }}</span><span class="badge badge-neutral" x-show="g.status === 'dismissed'">{{ __('Dismissed') }}</span></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="'badge-' + intentTone[g.intent]" x-text="data.intents[g.intent]"></span></td>
                        <td class="px-3 py-3"><span class="flex flex-wrap gap-1.5"><template x-for="id in gapComps(g)" :key="id"><span class="rounded-md border border-line px-1.5 py-0.5 text-xs text-ink" x-text="compName(id)"></span></template></span></td>
                        <td class="px-3 py-3"><span class="tabular-nums text-ink" x-text="Math.round(g.similarity * 100) + '%'"></span> <span class="block break-words text-xs text-muted" x-text="g.our_page || @js(__('No similar page'))"></span></td>
                        <td class="px-3 py-3 text-ink" x-text="data.content_types[g.content_type]"></td>
                        <td class="px-3 py-3"><span class="badge rounded-lg text-left leading-snug" :class="actionTone[g.action]" x-text="data.actions[g.action]"></span></td>
                        <td class="px-3 py-3 text-right"><span class="badge whitespace-nowrap" :class="prioTone(g.score)" x-text="prio(g.score) + ' · ' + g.score"></span></td>
                        <td class="w-14 px-2 py-3 text-center"><button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-surface text-muted transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-haspopup="menu" :aria-expanded="(menu.open && menu.kind === 'cg' && menu.id === g.id) ? 'true' : 'false'" :aria-label="@js(__('Actions for')) + ' ' + g.topic" @click.stop="openMenu($event, 'cg', g.id)"><x-icon name="dots" class="h-5 w-5" /></button></td>
                    </tr>
                </template>
                <tr class="table-row" x-show="cRows.length === 0"><td colspan="8" class="px-5 py-10 text-center text-muted">{{ __('No content gaps match these filters.') }}
                    <button type="button" class="ml-2 font-semibold text-action hover:underline" @click="clearFilters()">{{ __('Clear filters') }}</button></td></tr>
            </tbody>
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
        <span><span x-text="cRows.length"></span> {{ __('gaps') }} · {{ __('page') }} <span x-text="Math.min(cPage, cPages)"></span> / <span x-text="cPages"></span></span>
        <span class="flex gap-2"><button type="button" class="btn-secondary" :disabled="cPage <= 1" @click="cPage--">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="cPage >= cPages" @click="cPage++">{{ __('Next') }}</button></span>
    </div>
</div>
