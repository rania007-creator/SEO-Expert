{{-- Report history: status chips, search, sort, pagination, row menu with download, share, regenerate, delete. Polled while a report is in progress. --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Filter by status') }}">
            <button type="button" class="badge cursor-pointer" :class="fStatus === '' ? 'badge-info' : 'badge-neutral'" @click="fStatus = ''; page = 1">{{ __('All') }} · <span x-text="visItems.length"></span></button>
            <template x-for="(l, k) in data.statuses" :key="k"><button type="button" class="badge cursor-pointer" :class="fStatus === k ? 'badge-info' : 'badge-neutral'" @click="fStatus = k; page = 1" x-text="l + ' · ' + countOf(k)"></button></template>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 basis-full flex-1 sm:basis-auto sm:max-w-sm"><label for="rq" class="sr-only">{{ __('Search reports') }}</label><x-text-input id="rq" icon="search" x-model="q" @input="page = 1" :placeholder="__('Search title or author')" class="w-full" /></div>
            <button type="button" class="btn-secondary" :disabled="filterCount === 0" @click="resetFilters()"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset filters') }}</button>
        </div>
    </div>

    <div class="table-scroll border-t border-line">
        <table class="w-full text-sm">
            <thead class="table-head"><tr>
                <th scope="col" class="px-4 py-3 text-left" :aria-sort="aria('title')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('title')">{{ __('Report') }}<span x-text="arrow('title')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-left md:table-cell" :aria-sort="aria('period')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('period')">{{ __('Period') }}<span x-text="arrow('period')"></span></button></th>
                <th scope="col" class="px-3 py-3 text-left" :aria-sort="aria('status')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('status')">{{ __('Status') }}<span x-text="arrow('status')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-left lg:table-cell" :aria-sort="aria('created')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('created')">{{ __('Created') }}<span x-text="arrow('created')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-right xl:table-cell" :aria-sort="aria('size')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('size')">{{ __('Size') }}<span x-text="arrow('size')"></span></button></th>
                <th scope="col" class="w-20 px-3 py-3 text-right">{{ __('Actions') }}</th>
            </tr></thead>
            <tbody>
                <template x-for="r in pageRows" :key="r.id">
                    <tr class="table-row align-top" :class="highlight === r.id ? 'bg-canvas' : ''">
                        <td class="px-4 py-3"><a x-show="r.status === 'ready'" :href="r.download_url" class="block max-w-xs break-words text-left font-medium text-ink hover:underline focus:outline-none focus-visible:underline" x-text="r.title"></a><span x-show="r.status !== 'ready'" class="block max-w-xs break-words font-medium text-ink" x-text="r.title"></span>
                            <p class="mt-0.5 text-xs text-muted"><span x-text="r.sections.length"></span> {{ __('sections') }} · <span x-text="r.by"></span><span x-show="r.scheduled"> · {{ __('scheduled') }}</span></p>
                            <p class="mt-1 max-w-md text-xs text-danger" x-show="r.status === 'failed'" x-text="r.error"></p>
                            <p class="mt-1 text-xs text-muted" x-show="shareActive(r)">{{ __('Shared link active until') }} <span x-text="fmtAt(r.share && r.share.expires)"></span></p></td>
                        <td class="hidden whitespace-nowrap px-3 py-3 text-muted md:table-cell"><span x-text="fmtDay(r.period_start)"></span> – <span x-text="fmtDay(r.period_end)"></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="statusTone(r.status)" x-text="data.statuses[r.status]"></span>
                            <div class="mt-2 h-1.5 w-24 overflow-hidden rounded-full bg-line" x-show="r.status === 'generating' || r.status === 'queued'" role="progressbar" aria-label="{{ __('In progress') }}"><div class="h-full w-1/3 animate-pulse rounded-full bg-action"></div></div></td>
                        <td class="hidden whitespace-nowrap px-3 py-3 text-muted lg:table-cell" x-text="fmtAt(r.created)"></td>
                        <td class="hidden whitespace-nowrap px-3 py-3 text-right tabular-nums text-muted xl:table-cell" x-text="r.status === 'ready' ? size(r.size_kb) + ' · ' + r.pages + ' {{ __('pages') }}' : '—'"></td>
                        <td class="px-3 py-3 text-right"><button type="button" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :aria-label="@js(__('Actions for')) + ' ' + r.title" aria-haspopup="menu" :aria-expanded="menu.open && menu.kind === 'report' && menu.id === r.id" @click="openMenu($event, 'report', r.id)"><x-icon name="dots" class="h-5 w-5" /></button></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="px-5 py-10 text-center" x-show="rows.length === 0">
        <p class="font-medium text-ink" x-text="visItems.length === 0 ? @js(__('No reports yet')) : @js(__('No reports match your filters'))"></p>
        <p class="mt-1 text-sm text-muted" x-text="visItems.length === 0 ? @js(__('Create your first report from the New report tab.')) : @js(__('Try a different search or reset the filters.'))"></p>
        <button type="button" class="btn-primary mt-4" x-show="visItems.length === 0" @click="tab = 'create'"><x-icon name="plus" class="h-5 w-5" />{{ __('New report') }}</button>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted" x-show="rows.length > per">
        <span x-text="rows.length + ' ' + @js(__('reports'))"></span>
        <span class="flex items-center gap-2"><button type="button" class="btn-secondary" :disabled="page <= 1" @click="page = Math.max(1, page - 1)">{{ __('Previous') }}</button><span x-text="Math.min(page, pages) + ' / ' + pages"></span><button type="button" class="btn-secondary" :disabled="page >= pages" @click="page = Math.min(pages, page + 1)">{{ __('Next') }}</button></span>
    </div>
</div>
<p class="mt-3 text-xs text-muted">{{ __('Reports are kept for :days days, then removed automatically.', ['days' => $rp['meta']['retention_days']]) }}</p>
