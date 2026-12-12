{{-- Keywords table (M6.8): search, filters, sort, pagination, sparkline. Volume/difficulty only with a provider (no invented numbers). --}}
<div class="space-y-6" x-show="all.length > 0">
    @include('keywords.partials._controls')

    <div class="card overflow-hidden">
        <div class="space-y-4 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0 flex-1 sm:max-w-sm"><label for="kq" class="sr-only">{{ __('Search keywords') }}</label><x-text-input id="kq" icon="search" x-model="q" @input="page = 1" :placeholder="__('Search keyword or URL')" class="w-full" /></div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn-primary" x-show="canManage" @click="openAdd()"><x-icon name="plus" class="h-5 w-5" />{{ __('Add keyword') }}</button>
                    <button type="button" class="btn-secondary" x-show="canManage" @click="importOpen = true; importError = ''; importPreview = null"><x-icon name="upload" class="h-5 w-5" />{{ __('Import CSV') }}</button>
                    <span class="flex items-center gap-2"><button type="button" class="btn-secondary" @click="notWired(@js(__('Export CSV')), @js(__('The file would contain the keywords matching your filters.')))"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</button><x-google.not-wired :what="__('CSV export needs the backend')" /></span>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                <div><label for="f-intent" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Intent') }}</label>
                    <select id="f-intent" class="input" x-model="fIntent" @change="page = 1"><option value="">{{ __('All intents') }}</option>
                        <template x-for="(l, k) in data.intents" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="f-pos" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Position') }}</label>
                    <select id="f-pos" class="input" x-model="fBucket" @change="page = 1"><option value="">{{ __('Any position') }}</option><option value="top3">{{ __('Top 3') }}</option><option value="top10">{{ __('4 to 10') }}</option><option value="top20">{{ __('11 to 20') }}</option><option value="beyond">{{ __('Beyond 20') }}</option><option value="none">{{ __('Not ranking yet') }}</option></select></div>
                <div><label for="f-trend" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Trend') }}</label>
                    <select id="f-trend" class="input" x-model="fTrend" @change="page = 1"><option value="">{{ __('Any trend') }}</option><option value="improving">{{ __('Improving') }}</option><option value="declining">{{ __('Declining') }}</option><option value="stable">{{ __('Stable') }}</option></select></div>
                <div><label for="f-track" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Tracking') }}</label>
                    <select id="f-track" class="input" x-model="fTracked" @change="page = 1"><option value="">{{ __('Tracked and untracked') }}</option><option value="tracked">{{ __('Tracked') }}</option><option value="untracked">{{ __('Untracked') }}</option></select></div>
                <div><label for="f-tag" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Tag') }}</label>
                    <select id="f-tag" class="input" x-model="fTag" @change="page = 1"><option value="">{{ __('All tags') }}</option><template x-for="t in tags" :key="t"><option :value="t" x-text="t"></option></template></select></div>
                <div><label for="f-per" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Rows per page') }}</label>
                    <select id="f-per" class="input" x-model.number="per" @change="page = 1"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select></div>
            </div>
            <p class="flex flex-wrap items-center gap-3 text-xs text-muted" x-show="!hasProvider"><x-icon name="exclamation" class="h-4 w-4 shrink-0" />{{ __('Search volume and difficulty are not available: no keyword-data provider is connected. Nothing is estimated.') }}
                <button type="button" class="font-semibold text-action hover:underline" @click="notWired(@js(__('Connect a keyword-data provider')), @js(__('Providers such as Semrush or Ahrefs need the Module 6 backend and an API key.')))">{{ __('Connect a provider') }}</button> <x-google.not-wired /></p>
        </div>

        <div class="table-scroll border-t border-line">
            <table class="w-full min-w-[64rem] text-sm">
                <thead class="table-head"><tr>
                    @php($cols = [['query', __('Keyword'), 'left'], ['intent', __('Intent'), 'left'], ['volume', __('Volume'), 'right', 'provider'], ['difficulty', __('Difficulty'), 'right', 'provider'], ['position', __('Position'), 'right'], ['clicks', __('Clicks'), 'right'], ['impressions', __('Impressions'), 'right'], ['ctr', __('CTR'), 'right']])
                    @foreach ($cols as $col)
                        <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-{{ $col[2] }}" :aria-sort="aria('{{ $col[0] }}')" @if (($col[3] ?? null) === 'provider') x-show="hasProvider" @endif>
                            <button type="button" class="hover:text-ink" @click="sortBy('{{ $col[0] }}')">{{ $col[1] }}<span aria-hidden="true" x-text="arrow('{{ $col[0] }}')"></span></button></th>
                    @endforeach
                    <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-left">{{ __('Ranking URL') }}</th>
                    <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-right" :aria-sort="aria('score')"><button type="button" class="hover:text-ink" @click="sortBy('score')">{{ __('Opportunity') }}<span aria-hidden="true" x-text="arrow('score')"></span></button></th>
                    <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-left" :aria-sort="aria('trend')"><button type="button" class="hover:text-ink" @click="sortBy('trend')">{{ __('Trend') }}<span aria-hidden="true" x-text="arrow('trend')"></span></button></th>
                </tr></thead>
                <tbody>
                    <template x-for="k in pageRows" :key="k.id">
                        <tr class="table-row cursor-pointer align-middle transition hover:bg-canvas" @click="open(k.id)">
                            <td class="max-w-xs px-4 py-3">
                                <button type="button" class="text-left font-medium text-ink hover:text-action focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click.stop="open(k.id)"><span class="break-words" x-text="k.query"></span></button>
                                <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-muted">
                                    <span class="badge badge-neutral" x-show="!k.tracked">{{ __('Untracked') }}</span>
                                    <span class="badge badge-info" x-show="k.added">{{ __('Added here') }}</span>
                                    <template x-for="t in k.tags" :key="t"><span class="rounded-md border border-line px-1.5 py-0.5" x-text="t"></span></template></span></td>
                            <td class="px-4 py-3"><span class="badge" :class="'badge-' + intentTone[k.intent]" x-text="data.intents[k.intent]"></span><span class="ml-1 text-xs text-muted" x-show="k.intent_manual" title="{{ __('Set by hand') }}">✎</span></td>
                            <td class="px-4 py-3 text-right tabular-nums text-ink" x-show="hasProvider" x-text="nf(k.volume)"></td>
                            <td class="px-4 py-3 text-right tabular-nums text-ink" x-show="hasProvider" x-text="k.difficulty === null ? '—' : k.difficulty"></td>
                            <td class="px-4 py-3 text-right tabular-nums font-semibold text-ink" x-text="pos(k.position)"></td>
                            <td class="px-4 py-3 text-right tabular-nums text-ink" x-text="nf(c(k))"></td>
                            <td class="px-4 py-3 text-right tabular-nums text-ink" x-text="nf(im(k))"></td>
                            <td class="px-4 py-3 text-right tabular-nums text-ink" x-text="ctr(k) === null ? '—' : pct(ctr(k))"></td>
                            <td class="max-w-[14rem] px-4 py-3"><span class="break-all text-xs text-muted" x-text="k.url ? k.url.replace('https://', '') : '—'"></span></td>
                            <td class="px-4 py-3 text-right"><template x-if="topOpp(k)"><span class="inline-flex items-center gap-1.5"><span class="badge" :class="'badge-' + typeTone[topOpp(k).type]" x-text="label(topOpp(k).type)"></span><span class="font-semibold tabular-nums text-ink" x-text="topOpp(k).score"></span></span></template><template x-if="!topOpp(k)"><span class="text-muted">—</span></template></td>
                            <td class="px-4 py-3">
                                <template x-if="k.position !== null"><span class="flex items-center gap-2">
                                    <svg viewBox="0 0 80 24" class="h-6 w-20 shrink-0" :class="trend(k) === 'declining' ? 'text-danger' : trend(k) === 'improving' ? 'text-success' : 'text-muted'" role="img" :aria-label="'{{ __('Position trend') }}: ' + trend(k)"><polyline fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" :points="spark(k)"/></svg>
                                    <span class="text-xs tabular-nums" :class="trend(k) === 'declining' ? 'text-danger' : trend(k) === 'improving' ? 'text-success' : 'text-muted'" x-text="dPos(k) > 0 ? '▲ ' + dPos(k).toFixed(1) : dPos(k) < 0 ? '▼ ' + Math.abs(dPos(k)).toFixed(1) : '–'"></span></span></template>
                                <template x-if="k.position === null"><span class="text-xs text-muted">{{ __('Waiting for data') }}</span></template></td>
                        </tr>
                    </template>
                    <tr class="table-row" x-show="rows.length === 0"><td colspan="11" class="px-5 py-10 text-center text-muted">{{ __('No keywords match these filters.') }}
                        <button type="button" class="ml-2 font-semibold text-action hover:underline" x-show="filtersActive" @click="clearFilters()">{{ __('Clear filters') }}</button></td></tr>
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
            <span><span x-text="rows.length"></span> {{ __('keywords') }} · {{ __('page') }} <span x-text="Math.min(page, pageCount)"></span> / <span x-text="pageCount"></span></span>
            <span class="flex gap-2"><button type="button" class="btn-secondary" :disabled="page <= 1" @click="page--">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="page >= pageCount" @click="page++">{{ __('Next') }}</button></span>
        </div>
    </div>
</div>
