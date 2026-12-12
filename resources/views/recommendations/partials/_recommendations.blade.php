{{-- Recommendations list: search, filters, sort, pagination, row menu. Sample data only. --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 basis-full flex-1 sm:basis-auto sm:max-w-sm"><label for="rq" class="sr-only">{{ __('Search recommendations') }}</label><x-text-input id="rq" icon="search" x-model="q" @input="rPage = 1" :placeholder="__('Search title or page')" class="w-full" /></div>
            <span class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-primary" :disabled="!canManage || aiOff || limitReached" @click="notWired(@js(__('Generate recommendations')), @js(__('Generating recommendations runs the AI pipeline on the Module 8 backend, which has not been built.')))"><x-icon name="plus" class="h-5 w-5" />{{ __('Generate') }}</button><x-google.not-wired :what="__('Needs the Module 8 backend')" />
                <button type="button" class="btn-secondary" @click="notWired(@js(__('Export CSV')), @js(__('The file would contain the recommendations matching your filters.')))"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</button><x-google.not-wired :what="__('CSV export needs the backend')" />
            </span>
        </div>
        <div class="rounded-xl border border-line bg-canvas p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Filters') }}<span class="badge badge-info normal-case tracking-normal" x-show="filterCount > 0" x-text="filterCount + ' ' + @js(__('active'))"></span></p>
                <button type="button" class="btn-secondary" :disabled="!filtersActive" @click="resetFilters()"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset filters') }}</button></div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div><label for="rf-cat" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Category') }}</label>
                    <select id="rf-cat" class="input" x-model="fCat" @change="rPage = 1"><option value="">{{ __('All categories') }}</option><template x-for="(l, k) in data.categories" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="rf-prio" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Priority') }}</label>
                    <select id="rf-prio" class="input" x-model="fPrio" @change="rPage = 1"><option value="">{{ __('Any priority') }}</option><template x-for="(l, k) in data.priorities" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="rf-src" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Source') }}</label>
                    <select id="rf-src" class="input" x-model="fSource" @change="rPage = 1"><option value="">{{ __('All sources') }}</option><template x-for="(l, k) in data.sources" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="rf-status" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Status') }}</label>
                    <select id="rf-status" class="input" x-model="fStatus" @change="rPage = 1"><option value="active">{{ __('New and accepted') }}</option><option value="new">{{ __('New') }}</option><option value="accepted">{{ __('Accepted') }}</option><option value="done">{{ __('Done') }}</option><option value="dismissed">{{ __('Dismissed') }}</option><option value="all">{{ __('All') }}</option></select></div>
            </div>
        </div>
    </div>

    <div class="table-scroll overflow-y-hidden border-t border-line">
        <table class="w-full text-sm">
            <thead class="table-head"><tr>
                <th scope="col" class="px-4 py-3 text-left" :aria-sort="aria('title')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('title')">{{ __('Recommendation') }}<span x-text="arrow('title')"></span></button></th>
                <th scope="col" class="px-3 py-3 text-left" :aria-sort="aria('priority')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('priority')">{{ __('Priority') }}<span x-text="arrow('priority')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-left md:table-cell" :aria-sort="aria('impact')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('impact')">{{ __('Impact') }}<span x-text="arrow('impact')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-left md:table-cell" :aria-sort="aria('effort')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('effort')">{{ __('Effort') }}<span x-text="arrow('effort')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-right lg:table-cell" :aria-sort="aria('confidence')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('confidence')">{{ __('Confidence') }}<span x-text="arrow('confidence')"></span></button></th>
                <th scope="col" class="px-3 py-3 text-left" :aria-sort="aria('status')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('status')">{{ __('Status') }}<span x-text="arrow('status')"></span></button></th>
                <th scope="col" class="w-12 px-3 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody>
                <template x-for="r in rPageRows" :key="r.id">
                    <tr class="table-row cursor-pointer transition hover:bg-canvas" @click="recId = r.id">
                        <td class="px-4 py-3"><span class="break-words font-medium text-ink" x-text="r.title"></span>
                            <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-muted"><span x-text="label('categories', r.category)"></span><span aria-hidden="true">·</span><span class="break-all" x-text="r.url"></span>
                                <span class="badge" :class="r.ai ? 'badge-info' : 'badge-neutral'" x-text="r.ai ? @js(__('AI-written')) : @js(__('Template'))"></span></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="prioTone(r.priority)" x-text="label('priorities', r.priority)"></span></td>
                        <td class="hidden px-3 py-3 md:table-cell"><span class="badge" :class="levelTone(r.impact, true)" x-text="label('levels', r.impact)"></span></td>
                        <td class="hidden px-3 py-3 md:table-cell"><span class="badge" :class="levelTone(r.effort, false)" x-text="label('levels', r.effort)"></span></td>
                        <td class="hidden px-3 py-3 text-right lg:table-cell"><span class="badge" :class="confTone(r.confidence)" x-text="r.confidence + '%'"></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="statusTone(r.status)" x-text="label('statuses', r.status)"></span></td>
                        <td class="px-3 py-3 text-right" @click.stop><button type="button" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :aria-label="@js(__('Actions for')) + ' ' + r.title" aria-haspopup="menu" :aria-expanded="menu.open && menu.kind === 'rec' && menu.id === r.id" @click="openMenu($event, 'rec', r.id)"><x-icon name="dots" /></button></td>
                    </tr>
                </template>
                <tr class="table-row" x-show="rRows.length === 0"><td colspan="7" class="px-5 py-10 text-center text-muted">
                    <span x-show="visRecs.length === 0">{{ __('Nothing generated yet. Use the Generate button once the Module 8 backend exists.') }}</span>
                    <span x-show="visRecs.length > 0">{{ __('No recommendations match these filters.') }} <button type="button" class="font-semibold text-action hover:underline" @click="resetFilters()">{{ __('Reset filters') }}</button></span></td></tr>
            </tbody>
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
        <span><span x-text="rRows.length"></span> {{ __('recommendations') }} · {{ __('page') }} <span x-text="Math.min(rPage, rPages)"></span> / <span x-text="rPages"></span></span>
        <span class="flex items-center gap-2"><label for="rf-per" class="sr-only">{{ __('Rows per page') }}</label><select id="rf-per" class="input !w-auto" x-model.number="per" @change="rPage = 1"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select>
            <button type="button" class="btn-secondary" :disabled="rPage <= 1" @click="rPage--">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="rPage >= rPages" @click="rPage++">{{ __('Next') }}</button></span>
    </div>
</div>
