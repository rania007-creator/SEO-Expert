{{-- Action list: status chips, filters, search, sort, pagination, bulk bar (low risk only), row menu. Sample data only. --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Filter by status') }}">
            <button type="button" class="badge cursor-pointer" :class="fStatus === '' ? 'badge-info' : 'badge-neutral'" @click="fStatus = ''; page = 1">{{ __('All') }} · <span x-text="visItems.length"></span></button>
            <template x-for="(l, k) in data.statuses" :key="k"><button type="button" class="badge cursor-pointer" :class="fStatus === k ? 'badge-info' : 'badge-neutral'" @click="fStatus = k; page = 1" x-text="l + ' · ' + countOf(k)"></button></template>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 basis-full flex-1 sm:basis-auto sm:max-w-sm"><label for="aq" class="sr-only">{{ __('Search actions') }}</label><x-text-input id="aq" icon="search" x-model="q" @input="page = 1" :placeholder="__('Search title, page or element')" class="w-full" /></div>
            <span class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-secondary" @click="notWired(@js(__('Export CSV')), @js(__('The file would contain the actions matching your filters.')))"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</button><x-google.not-wired :what="__('CSV export needs the backend')" />
            </span>
        </div>
        <div class="rounded-xl border border-line bg-canvas p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Filters') }}<span class="badge badge-info normal-case tracking-normal" x-show="filterCount > 0" x-text="filterCount + ' ' + @js(__('active'))"></span></p>
                <button type="button" class="btn-secondary" :disabled="filterCount === 0" @click="resetFilters()"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset filters') }}</button></div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                <div><label for="af-risk" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Risk') }}</label>
                    <select id="af-risk" class="input" x-model="fRisk" @change="page = 1"><option value="">{{ __('Any risk') }}</option><template x-for="(l, k) in data.risks" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="af-type" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Type') }}</label>
                    <select id="af-type" class="input" x-model="fType" @change="page = 1"><option value="">{{ __('All types') }}</option><template x-for="(t, k) in data.types" :key="k"><option :value="k" x-text="t.label"></option></template></select></div>
                <div><label for="af-asg" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Assignee') }}</label>
                    <select id="af-asg" class="input" x-model="fAssignee" @change="page = 1"><option value="">{{ __('Anyone') }}</option><option value="none">{{ __('Unassigned') }}</option><template x-for="m in data.members" :key="m.id"><option :value="String(m.id)" x-text="m.name"></option></template></select></div>
                <div><label for="af-prio" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Priority') }}</label>
                    <select id="af-prio" class="input" x-model="fPrio" @change="page = 1"><option value="">{{ __('Any priority') }}</option><template x-for="(l, k) in data.priorities" :key="k"><option :value="k" x-text="l"></option></template></select></div>
                <div><label for="af-date" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Created') }}</label>
                    <select id="af-date" class="input" x-model="fDate" @change="page = 1"><option value="">{{ __('Any time') }}</option><option value="1">{{ __('Last 24 hours') }}</option><option value="3">{{ __('Last 3 days') }}</option><option value="7">{{ __('Last 7 days') }}</option></select></div>
            </div>
        </div>

        {{-- Bulk bar: low-risk actions only. High-risk and medium-risk actions can never be approved in bulk. --}}
        <div x-show="sel.length > 0" x-cloak class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-action bg-canvas px-4 py-3" role="region" aria-label="{{ __('Bulk actions') }}">
            <p class="text-sm text-ink"><span class="font-semibold" x-text="sel.length"></span> {{ __('low-risk actions selected.') }} <span class="text-muted">{{ __('High-risk actions are never part of a bulk approval.') }}</span></p>
            <span class="flex gap-2"><button type="button" class="btn-primary" :disabled="!canDecide" @click="openModal('bulk')"><x-icon name="check-circle" class="h-5 w-5" />{{ __('Approve selected') }}</button><button type="button" class="btn-secondary" @click="sel = []">{{ __('Clear selection') }}</button></span>
        </div>
        <p class="text-xs text-muted" x-show="canDecide">{{ __('Tick the boxes of low-risk actions that wait for approval to approve several at once.') }}</p>
    </div>

    <div class="table-scroll overflow-y-hidden border-t border-line">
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
                <tr class="table-row" x-show="rows.length === 0"><td colspan="8" class="px-5 py-10 text-center text-muted">
                    <span x-show="visItems.length === 0">{{ __('No actions yet. They appear here once recommendations are turned into actions.') }}</span>
                    <span x-show="visItems.length > 0">{{ __('No actions match these filters.') }} <button type="button" class="font-semibold text-action hover:underline" @click="resetFilters()">{{ __('Reset filters') }}</button></span></td></tr>
            </tbody>
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
        <span><span x-text="rows.length"></span> {{ __('actions') }} · {{ __('page') }} <span x-text="Math.min(page, pages)"></span> / <span x-text="pages"></span></span>
        <span class="flex items-center gap-2"><label for="af-per" class="sr-only">{{ __('Rows per page') }}</label><select id="af-per" class="input !w-auto" x-model.number="per" @change="page = 1"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select>
            <button type="button" class="btn-secondary" :disabled="page <= 1" @click="page--">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="page >= pages" @click="page++">{{ __('Next') }}</button></span>
    </div>
</div>
