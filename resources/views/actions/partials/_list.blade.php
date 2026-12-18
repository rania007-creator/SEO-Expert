{{-- Action list: status chips, filters, search, sort, pagination, bulk bar (low risk only), row menu. Real data from the server. --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Filter by status') }}">
            <button type="button" class="badge cursor-pointer" :class="fStatus === '' ? 'badge-info' : 'badge-neutral'" @click="fStatus = ''">{{ __('All') }} · <span x-text="data.meta.total"></span></button>
            <template x-for="(l, k) in data.statuses" :key="k"><button type="button" class="badge cursor-pointer" :class="fStatus === k ? 'badge-info' : 'badge-neutral'" @click="fStatus = k" x-text="l + ' · ' + countOf(k)"></button></template>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 basis-full flex-1 sm:basis-auto sm:max-w-sm"><label for="aq" class="sr-only">{{ __('Search actions') }}</label><x-text-input id="aq" icon="search" x-model="q" :placeholder="__('Search title, page or element')" class="w-full" /></div>
            <span class="flex flex-wrap items-center gap-2">
                <a class="btn-secondary" :href="exportUrl"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</a>
            </span>
        </div>
        <div class="rounded-xl border border-line bg-canvas p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Filters') }}<span class="badge badge-info normal-case tracking-normal" x-show="filterCount > 0" x-text="filterCount + ' ' + @js(__('active'))"></span></p>
                <button type="button" class="btn-secondary" :disabled="filterCount === 0" @click="resetFilters()"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset filters') }}</button></div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                <div><label for="af-risk" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Risk') }}</label>
                    <select id="af-risk" class="input" x-model="fRisk"><option value="">{{ __('Any risk') }}</option><template x-for="(l, k) in data.risks" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="af-type" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Type') }}</label>
                    <select id="af-type" class="input" x-model="fType"><option value="">{{ __('All types') }}</option><template x-for="(t, k) in data.types" :key="k"><option :value="k" x-text="t.label"></option></template></select></div>
                <div><label for="af-asg" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Assignee') }}</label>
                    <select id="af-asg" class="input" x-model="fAssignee"><option value="">{{ __('Anyone') }}</option><option value="none">{{ __('Unassigned') }}</option><template x-for="m in data.members" :key="m.id"><option :value="String(m.id)" x-text="m.name"></option></template></select></div>
                <div><label for="af-prio" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Priority') }}</label>
                    <select id="af-prio" class="input" x-model="fPrio"><option value="">{{ __('Any priority') }}</option><template x-for="(l, k) in data.priorities" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="af-date" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Created') }}</label>
                    <select id="af-date" class="input" x-model="fDate"><option value="">{{ __('Any time') }}</option><option value="1">{{ __('Last 24 hours') }}</option><option value="3">{{ __('Last 3 days') }}</option><option value="7">{{ __('Last 7 days') }}</option></select></div>
            </div>
        </div>

        {{-- Bulk bar: low-risk actions only. High-risk and medium-risk actions can never be approved in bulk. --}}
        <div x-show="sel.length > 0" x-cloak class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-action bg-canvas px-4 py-3" role="region" aria-label="{{ __('Bulk actions') }}">
            <p class="text-sm text-ink"><span class="font-semibold" x-text="sel.length"></span> {{ __('low-risk actions selected.') }} <span class="text-muted">{{ __('High-risk actions are never part of a bulk approval.') }}</span></p>
            <span class="flex gap-2"><button type="button" class="btn-primary" :disabled="!canDecide" @click="openModal('bulk')"><x-icon name="check-circle" class="h-5 w-5" />{{ __('Approve selected') }}</button><button type="button" class="btn-secondary" @click="sel = []">{{ __('Clear selection') }}</button></span>
        </div>
        <p class="text-xs text-muted" x-show="canDecide">{{ __('Tick the boxes of low-risk actions that wait for approval to approve several at once.') }}</p>
    </div>

    <div x-show="loadError" x-cloak class="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-canvas px-5 py-3 text-sm text-danger" role="alert">
        <span x-text="loadError"></span><button type="button" class="btn-secondary" @click="reload()">{{ __('Try again') }}</button>
    </div>
    <div class="table-scroll overflow-y-hidden border-t border-line transition-opacity" :class="loading ? 'opacity-60' : ''" :aria-busy="loading">
        <table class="w-full text-sm">
            <thead class="table-head"><tr>
                <th scope="col" class="w-10 px-4 py-3"><input type="checkbox" class="checkbox" :checked="allSelected" :disabled="selectable.length === 0" @change="toggleAll()" aria-label="{{ __('Select all eligible actions on this page') }}"></th>
                <th scope="col" class="px-3 py-3 text-left" :aria-sort="aria('title')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('title')">{{ __('Action') }}<span x-text="arrow('title')"></span></button></th>
                <th scope="col" class="px-3 py-3 text-left" :aria-sort="aria('risk')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('risk')">{{ __('Risk') }}<span x-text="arrow('risk')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-left md:table-cell" :aria-sort="aria('priority')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('priority')">{{ __('Priority') }}<span x-text="arrow('priority')"></span></button></th>
                <th scope="col" class="px-3 py-3 text-left" :aria-sort="aria('status')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('status')">{{ __('Status') }}<span x-text="arrow('status')"></span></button></th>
                <th scope="col" class="hidden px-3 py-3 text-left lg:table-cell">{{ __('Assignee') }}</th>
                <th scope="col" class="hidden px-3 py-3 text-left xl:table-cell" :aria-sort="aria('created')"><button type="button" class="font-semibold uppercase tracking-wider" @click="sortBy('created')">{{ __('Created') }}<span x-text="arrow('created')"></span></button></th>
                <th scope="col" class="w-12 px-3 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody>
                <template x-for="a in pageRows" :key="a.id">
                    <tr class="table-row cursor-pointer transition hover:bg-canvas" @click="detailId = a.id">
                        <td class="px-4 py-3" @click.stop><input type="checkbox" class="checkbox" :checked="sel.indexOf(a.id) !== -1" :disabled="!can(a, 'bulk')" @change="toggle(a.id)" :title="can(a, 'bulk') ? '' : @js(__('Only low-risk actions that wait for approval can be selected.'))" :aria-label="@js(__('Select')) + ' ' + a.title"></td>
                        <td class="px-3 py-3"><span class="break-words font-medium text-ink" x-text="a.title"></span>
                            <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-muted"><span x-text="typeLabel(a.type)"></span><span aria-hidden="true">·</span><span class="break-all" x-text="a.page"></span>
                                <span class="badge badge-info" x-show="a.ai && !a.edited">{{ __('AI suggestion — review') }}</span><span class="badge badge-neutral" x-show="a.edited">{{ __('Edited by a person') }}</span></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="riskTone(a.risk)" x-text="label('risks', a.risk)"></span></td>
                        <td class="hidden px-3 py-3 md:table-cell"><span class="badge" :class="prioTone(a.priority)" x-text="label('priorities', a.priority)"></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="statusTone(a.status)" x-text="label('statuses', a.status)"></span>
                            <span class="mt-1 block text-xs text-muted" x-show="a.status === 'scheduled'" x-text="fmt(a.scheduled_at)"></span></td>
                        <td class="hidden px-3 py-3 text-ink lg:table-cell" x-text="person(a.assignee)"></td>
                        <td class="hidden px-3 py-3 text-muted xl:table-cell" x-text="fmt(a.created)"></td>
                        <td class="px-3 py-3 text-right" @click.stop><button type="button" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :aria-label="@js(__('Actions for')) + ' ' + a.title" aria-haspopup="menu" :aria-expanded="menu.open && menu.id === a.id" @click="openMenu($event, a.id)"><x-icon name="dots" /></button></td>
                    </tr>
                </template>
                <tr class="table-row" x-show="items.length === 0 && !loadError"><td colspan="8" class="px-5 py-10 text-center text-muted">
                    <span x-show="data.meta.total === 0">{{ __('No actions yet. They appear here once recommendations are turned into actions.') }}</span>
                    <span x-show="data.meta.total > 0">{{ __('No actions match these filters.') }} <button type="button" class="font-semibold text-action hover:underline" @click="resetFilters()">{{ __('Reset filters') }}</button></span></td></tr>
            </tbody>
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
        <span aria-live="polite"><span x-show="pg.total > 0"><span x-text="pg.from"></span>–<span x-text="pg.to"></span> {{ __('of') }} </span><span x-text="pg.total"></span> {{ __('actions') }} · {{ __('page') }} <span x-text="pg.page"></span> / <span x-text="pages"></span><svg x-show="loading" x-cloak class="ml-2 inline h-4 w-4 animate-spin text-action" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg></span>
        <span class="flex items-center gap-2"><label for="af-per" class="sr-only">{{ __('Rows per page') }}</label><select id="af-per" class="input !w-auto" x-model.number="per"><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></select>
            <button type="button" class="btn-secondary" :disabled="page <= 1" @click="gotoPage(page - 1)">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="page >= pages" @click="gotoPage(page + 1)">{{ __('Next') }}</button></span>
    </div>
</div>
