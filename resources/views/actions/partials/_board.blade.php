{{-- Kanban-style board: one column per status. The search and filters of the Actions tab apply here too. --}}
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-muted">{{ __('Click a card to review it. The board uses the same search and filters as the Actions tab.') }} <span class="badge badge-info normal-case" x-show="filterCount > 0" x-text="filterCount + ' ' + @js(__('filters active'))"></span></p>
        <button type="button" class="btn-secondary" :disabled="filterCount === 0" @click="resetFilters()"><x-icon name="reset" class="h-5 w-5" />{{ __('Reset filters') }}</button>
    </div>
    <div class="table-scroll pb-2">
        <div class="flex min-w-max gap-4">
            <template x-for="(l, k) in data.statuses" :key="k">
                <section class="w-72 shrink-0 rounded-2xl border border-line bg-canvas p-3" :aria-label="l">
                    <h3 class="mb-3 flex items-center justify-between px-1 text-sm font-semibold text-ink"><span x-text="l"></span><span class="badge" :class="statusTone(k)" x-text="boardCount(k)"></span></h3>
                    <ul class="space-y-2">
                        <template x-for="a in colItems(k)" :key="a.id">
                            <li><button type="button" @click="detailId = a.id" class="w-full rounded-xl border border-line bg-surface p-3 text-left shadow-card transition hover:border-action focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                                <span class="block break-words text-sm font-medium text-ink" x-text="a.title"></span>
                                <span class="mt-1 block break-all text-xs text-muted" x-text="a.page"></span>
                                <span class="mt-2 flex flex-wrap items-center gap-1.5"><span class="badge" :class="riskTone(a.risk)" x-text="label('risks', a.risk)"></span><span class="badge" :class="prioTone(a.priority)" x-text="label('priorities', a.priority)"></span></span>
                                <span class="mt-2 block text-xs text-muted" x-text="person(a.assignee)"></span></button></li>
                        </template>
                        <li class="py-6 text-center text-xs text-muted" x-show="colItems(k).length === 0">{{ __('Nothing here') }}</li>
                        <li x-show="boardCount(k) > colItems(k).length" class="pt-1 text-center text-xs text-muted">{{ __('Showing the first') }} <span x-text="colItems(k).length"></span> {{ __('of') }} <span x-text="boardCount(k)"></span>. <button type="button" class="font-semibold text-action hover:underline" @click="fStatus = k; tab = 'list'">{{ __('See all') }}</button></li>
                    </ul>
                </section>
            </template>
        </div>
    </div>
</div>
