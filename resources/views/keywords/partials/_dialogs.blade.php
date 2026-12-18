{{-- Keyword detail drawer, add, import and provider dialogs, and the Module 8 notice. All changes are saved through the KeywordsController. --}}

{{-- Keyword detail (M6.8) --}}
<div x-show="selected" x-cloak class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="kd-title">
    <div class="absolute inset-0 bg-scrim" @click="selectedId = null"></div>
    <aside class="relative h-full w-full max-w-2xl overflow-y-auto bg-surface p-5 shadow-card sm:p-6">
        <template x-if="selected">
            <div class="space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><h2 id="kd-title" class="break-words text-lg font-semibold text-ink" x-text="selected.query"></h2>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span class="badge" :class="'badge-' + tone(selected)" x-text="intentLabel(selected)"></span>
                            <span class="badge badge-neutral" x-text="({gsc: @js(__('From Search Console')), manual: @js(__('Added by hand')), import: @js(__('Imported'))})[selected.source]"></span>
                            <span class="badge badge-neutral" x-show="!selected.tracked">{{ __('Untracked') }}</span></p></div>
                    <button type="button" class="rounded-lg p-1.5 text-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="selectedId = null" aria-label="{{ __('Close') }}"><x-icon name="x" /></button>
                </div>

                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Position') }}</dt><dd class="mt-1 text-xl font-bold text-ink tabular-nums" x-text="pos(selected.position)"></dd>
                        <dd class="text-xs tabular-nums" :class="dPos(selected) > 0 ? 'text-success' : dPos(selected) < 0 ? 'text-danger' : 'text-muted'" x-text="selected.position === null ? '' : (dPos(selected) > 0 ? '▲ ' : dPos(selected) < 0 ? '▼ ' : '') + Math.abs(dPos(selected)).toFixed(1) + ' {{ __('vs previous') }}'"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Clicks') }}</dt><dd class="mt-1 text-xl font-bold text-ink tabular-nums" x-text="nf(c(selected))"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Impressions') }}</dt><dd class="mt-1 text-xl font-bold text-ink tabular-nums" x-text="nf(im(selected))"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('CTR') }}</dt><dd class="mt-1 text-xl font-bold text-ink tabular-nums" x-text="ctr(selected) === null ? '—' : pct(ctr(selected))"></dd></div>
                </dl>

                <div class="rounded-xl border border-line p-4 text-sm">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Search volume and difficulty') }}</p>
                    <p class="mt-1 text-ink" x-show="hasProvider && selected.volume !== null"><span class="font-semibold tabular-nums" x-text="nf(selected.volume)"></span> {{ __('searches a month') }} · {{ __('difficulty') }} <span class="font-semibold tabular-nums" x-text="selected.difficulty === null ? '—' : selected.difficulty + ' / 100'"></span> <span class="text-xs text-muted" x-show="selected.provider_checked_at" x-text="'(' + @js(__('checked')) + ' ' + selected.provider_checked_at + ')'"></span></p>
                    <p class="mt-1 text-muted" x-show="!hasProvider">{{ __('Not available: no keyword-data provider is connected.') }}</p>
                    <p class="mt-1 text-muted" x-show="hasProvider && selected.volume === null">{{ __('Not available: the provider has no figures for this keyword (yet).') }}</p>
                </div>

                <div x-show="hasHistory">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-semibold text-ink">{{ __('Clicks and position history') }}</h3>
                        <div class="flex gap-1.5" role="group" aria-label="{{ __('Date range') }}">@foreach ([7, 28, 90] as $n)<button type="button" @click="range = {{ $n }}" :aria-pressed="range === {{ $n }}" class="rounded-lg border px-2.5 py-1 text-xs font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :class="range === {{ $n }} ? 'border-action bg-action text-white' : 'border-line text-muted hover:bg-canvas'">{{ $n }} {{ __('days') }}</button>@endforeach</div></div>
                    <x-google.chart :label="__('Clicks and position history')" config="detailChart" height="h-60" />
                </div>
                <p class="rounded-xl border border-dashed border-line p-4 text-sm text-muted" x-show="!hasHistory">{{ __('This keyword has no Search Console data yet, so there is no history to show.') }}</p>

                <div>
                    <h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Ranking URLs') }}</h3>
                    <div class="table-scroll rounded-xl border border-line"><table class="w-full min-w-[30rem] text-sm"><thead class="table-head"><tr><th class="px-3 py-2.5 text-left" scope="col">{{ __('URL') }}</th><th class="px-3 py-2.5 text-right" scope="col">{{ __('Position') }}</th><th class="px-3 py-2.5 text-right" scope="col">{{ __('Clicks') }}</th><th class="px-3 py-2.5 text-right" scope="col">{{ __('Impressions') }}</th></tr></thead>
                        <tbody><template x-for="u in selected.urls" :key="u.url"><tr class="table-row"><td class="break-all px-3 py-2.5 text-ink" x-text="u.url.replace('https://', '')"></td><td class="px-3 py-2.5 text-right tabular-nums" x-text="pos(u.position)"></td><td class="px-3 py-2.5 text-right tabular-nums" x-text="nf(u.clicks)"></td><td class="px-3 py-2.5 text-right tabular-nums" x-text="nf(u.impressions)"></td></tr></template>
                            <tr class="table-row" x-show="selected.urls.length === 0"><td colspan="4" class="px-3 py-5 text-center text-muted">{{ __('No ranking URL yet.') }}</td></tr></tbody></table></div>
                    <p class="mt-2 text-xs text-warning" x-show="selected.urls.length > 1">{{ __('More than one URL ranks for this keyword: potential cannibalization.') }}</p>
                </div>

                <div x-show="topOpp(selected)" class="rounded-xl border border-line bg-canvas p-4 text-sm">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Best opportunity') }}</p>
                    <template x-if="topOpp(selected)"><div class="mt-1 space-y-1"><p><span class="badge" :class="'badge-' + typeTone[topOpp(selected).type]" x-text="label(topOpp(selected).type)"></span> <span class="ml-1 font-semibold tabular-nums" x-text="'{{ __('Score') }} ' + topOpp(selected).score + ' · +' + nf(topOpp(selected).gain) + ' {{ __('clicks') }}'"></span></p>
                        <p class="text-muted" x-text="topOpp(selected).evidence"></p>
                        <span class="flex items-center gap-2 pt-1" x-show="canManage"><button type="button" class="btn-secondary" @click="notWired(@js(__('Create recommendation')), @js(__('Recommendations are built by Module 8, which has not been built yet. This opportunity is stored with its evidence and score, ready for it.')))">{{ __('Create recommendation') }}</button><x-google.not-wired :what="__('Needs Module 8')" /></span></div></template>
                </div>

                <div>
                    <h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Related keywords') }}</h3>
                    <div class="flex flex-wrap gap-2"><template x-for="r in selected.related" :key="r.id"><button type="button" class="rounded-xl border border-line px-3 py-1.5 text-sm text-ink transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="open(r.id)" x-text="r.query"></button></template>
                        <span class="text-sm text-muted" x-show="selected.related.length === 0">{{ __('None yet.') }}</span></div>
                    <p class="mt-2 text-xs text-muted">{{ __('From queries that rank for the same page. Provider suggestions appear below once a provider is connected.') }}</p>
                    <div class="mt-3" x-show="hasProvider"><h4 class="mb-1 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Provider suggestions') }}</h4>
                        <ul class="space-y-1 text-sm"><template x-for="r in relatedProvider.items" :key="r.keyword"><li class="flex flex-wrap justify-between gap-2 text-ink"><span class="break-words" x-text="r.keyword"></span><span class="tabular-nums text-muted" x-text="(r.volume === null ? '—' : nf(r.volume)) + ' / ' + (r.difficulty === null ? '—' : r.difficulty)"></span></li></template></ul>
                        <p class="text-sm text-muted" x-show="relatedProvider.loaded && relatedProvider.items.length === 0 && !relatedProvider.error">{{ __('The provider has no suggestions for this keyword.') }}</p>
                        <p class="text-sm text-danger" x-show="relatedProvider.error" x-text="relatedProvider.error"></p></div>
                </div>

                <div class="space-y-4 border-t border-line pt-5" >
                    <h3 class="text-sm font-semibold text-ink">{{ __('Manage') }}</h3>
                    <p class="text-sm text-muted" x-show="!canManage">{{ __('Your role can view keywords but not change them.') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label for="kd-intent" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Search intent') }}</label>
                            <select id="kd-intent" class="input" :disabled="!canManage || busy" :value="selected.intent || ''" @change="if ($event.target.value) { setIntent(selected, $event.target.value); }"><option value="" disabled>{{ __('Not clear') }}</option><template x-for="(l, k) in data.intents" :key="k"><option :value="k" :selected="selected.intent === k" x-text="l"></option></template></select>
                            <p class="mt-1 text-xs text-muted"><span x-text="selected.intent_manual ? @js(__('Set by hand.')) : (selected.intent ? @js(__('Suggested automatically.')) : @js(__('Not clear from the words alone; choose one.')))"></span> <button type="button" class="font-semibold text-action hover:underline" x-show="canManage && selected.intent_manual" @click="resetIntent(selected)">{{ __('Use the automatic suggestion') }}</button></p></div>
                        <div class="flex items-end"><label class="flex items-center gap-2 pb-2.5 text-sm text-ink"><input type="checkbox" class="checkbox" :checked="selected.tracked" :disabled="!canManage || busy" @change="toggleTracked(selected)">{{ __('Track this keyword') }}</label></div>
                    </div>
                    <div><span class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Tags') }}</span>
                        <div class="flex flex-wrap items-center gap-2"><template x-for="t in selected.tags" :key="t"><span class="inline-flex items-center gap-1 rounded-lg border border-line px-2 py-1 text-sm text-ink"><span x-text="t"></span><button type="button" class="text-muted hover:text-danger" x-show="canManage" @click="removeTag(selected, t)" :aria-label="'{{ __('Remove tag') }} ' + t"><x-icon name="x" class="h-3.5 w-3.5" /></button></span></template>
                            <span class="text-sm text-muted" x-show="selected.tags.length === 0">{{ __('No tags.') }}</span></div>
                        <form class="mt-2 flex gap-2" x-show="canManage" @submit.prevent="addTag(selected)"><label for="kd-tag" class="sr-only">{{ __('New tag') }}</label><input id="kd-tag" class="input" maxlength="30" x-model="tagDraft" placeholder="{{ __('New tag') }}"><button type="submit" class="btn-secondary">{{ __('Add') }}</button></form></div>
                    <div x-show="canManage"><button type="button" class="btn-secondary text-danger" @click="removeKeyword(selected)">{{ __('Delete keyword') }}</button></div>
                </div>
            </div>
        </template>
    </aside>
</div>

{{-- Add keyword --}}
<div x-show="addOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="add-title">
    <div class="absolute inset-0 bg-scrim" @click="addOpen = false"></div>
    <form class="card relative max-h-full w-full max-w-lg space-y-4 overflow-y-auto p-6" @submit.prevent="submitAdd()" novalidate>
        <h2 id="add-title" class="text-base font-semibold text-ink">{{ __('Add a keyword') }}</h2>
        <div><label for="add-q" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Keyword') }}</label><input id="add-q" class="input" maxlength="300" x-model="form.query" :aria-invalid="!!formErrors.query" aria-describedby="add-q-err" autocomplete="off">
            <p id="add-q-err" class="mt-1 text-sm text-danger" x-show="formErrors.query" x-text="formErrors.query" role="alert"></p></div>
        <div><label for="add-u" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Target URL (optional)') }}</label><input id="add-u" class="input" type="url" placeholder="https://" x-model="form.url" :aria-invalid="!!formErrors.url">
            <p class="mt-1 text-sm text-danger" x-show="formErrors.url" x-text="formErrors.url" role="alert"></p></div>
        <div><label for="add-t" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Tags (optional, comma separated)') }}</label><input id="add-t" class="input" x-model="form.tags"></div>
        <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" class="checkbox" x-model="form.tracked">{{ __('Track this keyword') }}</label>
                <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" @click="addOpen = false">{{ __('Cancel') }}</button><button type="submit" class="btn-primary" :disabled="busy">{{ __('Add keyword') }}</button></div>
    </form>
</div>

{{-- Import CSV --}}
<div x-show="importOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="imp-title">
    <div class="absolute inset-0 bg-scrim" @click="importOpen = false"></div>
    <div class="card relative max-h-full w-full max-w-xl space-y-4 overflow-y-auto p-6">
        <h2 id="imp-title" class="text-base font-semibold text-ink">{{ __('Import keywords from CSV') }}</h2>
        <p class="text-sm text-muted">{{ __('One keyword per line: keyword, optional URL, optional tags separated by semicolons. Up to 1,000 rows and 1 MB. Duplicates are merged.') }}</p>
        <div><label for="imp-file" class="mb-1.5 block text-sm font-medium text-ink">{{ __('CSV file') }}</label><input id="imp-file" type="file" accept=".csv,.txt,text/csv,text/plain" class="input" @change="readFile($event)"></div>
        <div><label for="imp-text" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Or paste the rows') }}</label><textarea id="imp-text" rows="5" class="input font-mono text-xs" x-model="importText" placeholder="keyword,url,tags&#10;trail running socks,https://example-shop.com/socks,trail;socks"></textarea></div>
        <p class="text-sm text-danger" x-show="importError" x-text="importError" role="alert"></p>
        <div class="rounded-xl border border-line bg-canvas p-4 text-sm" x-show="importPreview">
            <template x-if="importPreview"><div class="space-y-1"><p class="text-ink"><span class="font-semibold tabular-nums" x-text="importPreview.new"></span> {{ __('new keywords ready') }} · <span class="tabular-nums" x-text="importPreview.existing"></span> {{ __('already exist (merged)') }} · <span class="tabular-nums" x-text="importPreview.duplicates"></span> {{ __('duplicates in the file') }} · <span class="tabular-nums" x-text="importPreview.invalid"></span> {{ __('invalid rows skipped') }}</p>
                <ul class="max-h-32 list-disc space-y-0.5 overflow-y-auto pl-5 text-muted"><template x-for="r in importPreview.sample" :key="r"><li class="break-words" x-text="r"></li></template></ul></div></template>
        </div>
        <p class="text-xs text-muted">{{ __('Nothing is saved until you press Import. Existing keywords are not duplicated: a new URL or tags are added to them.') }}</p>
        <div class="flex flex-wrap justify-end gap-2"><button type="button" class="btn-secondary" @click="importOpen = false">{{ __('Cancel') }}</button>
            <button type="button" class="btn-secondary" @click="parseImport()" :disabled="!importText.trim()">{{ __('Check rows') }}</button>
            <button type="button" class="btn-primary" @click="confirmImport()" :disabled="busy || !importPreview || (importPreview.new + importPreview.existing) === 0">{{ __('Import') }}</button></div>
    </div>
</div>

{{-- Connect a keyword-data provider (owner). The key is sent once, stored encrypted and never shown again. --}}
<div x-show="providerOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="prov-title">
    <div class="absolute inset-0 bg-scrim" @click="providerOpen = false"></div>
    <form class="card relative max-h-full w-full max-w-lg space-y-4 overflow-y-auto p-6" @submit.prevent="connectProvider()" novalidate>
        <h2 id="prov-title" class="text-base font-semibold text-ink">{{ __('Connect a keyword-data provider') }}</h2>
        <p class="text-sm text-muted">{{ __('A provider adds search volume and difficulty. Without one these figures stay "not available"; nothing is estimated. Use your own API key: it is stored encrypted for this project only.') }}</p>
        <div><label for="prov-name" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Provider') }}</label>
            <select id="prov-name" class="input" x-model="providerForm.provider"><option value="semrush">Semrush</option><option value="ahrefs">Ahrefs</option></select></div>
        <div><label for="prov-key" class="mb-1.5 block text-sm font-medium text-ink">{{ __('API key') }}</label><input id="prov-key" type="password" class="input" autocomplete="off" maxlength="200" x-model="providerForm.key" :aria-invalid="!!providerError">
            <p class="mt-1 text-sm text-danger" x-show="providerError" x-text="providerError" role="alert"></p></div>
        <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" @click="providerOpen = false">{{ __('Cancel') }}</button><button type="submit" class="btn-primary" :disabled="busy">{{ __('Connect') }}</button></div>
    </form>
</div>

{{-- "Needs another module" dialog: shown instead of pretending that an action worked. --}}
<div x-show="unwired" x-cloak class="fixed inset-0 z-[55] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="unwired-title">
    <div class="absolute inset-0 bg-scrim" @click="unwired = null"></div>
    <div class="card relative w-full max-w-md space-y-3 p-6" @click.outside="unwired = null">
        <div class="flex items-center gap-3"><span class="tint-icon flex h-11 w-11 items-center justify-center rounded-xl" style="--tone: var(--color-warning)"><x-icon name="exclamation" class="h-5 w-5" /></span>
            <h2 id="unwired-title" class="text-base font-semibold text-ink"><span x-text="unwired?.action"></span>: {{ __('not available yet') }}</h2></div>
        <p class="text-sm text-muted">{{ __('This action needs another module that has not been built yet. Nothing was sent, changed or saved.') }}</p>
        <p class="text-sm text-muted" x-show="unwired?.detail" x-text="unwired?.detail"></p>
        <div class="flex justify-end"><button type="button" class="btn-primary" @click="unwired = null">{{ __('Understood') }}</button></div>
    </div>
</div>
