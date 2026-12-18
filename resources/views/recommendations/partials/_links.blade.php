{{-- Internal linking suggestions (M8.8). --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <p class="text-sm text-muted">{{ __('Pages that should link to each other, with the anchor text and the reason. Accepting here only records your decision; adding the link to a page needs the execution module.') }}</p>
        <div class="grid gap-3 sm:grid-cols-2 lg:max-w-2xl">
            <div><label for="lq" class="sr-only">{{ __('Search link ideas') }}</label><x-text-input id="lq" icon="search" x-model="linkQ" :placeholder="__('Search page, target or anchor')" class="w-full" /></div>
            <div><label for="lstatus" class="sr-only">{{ __('Status') }}</label><select id="lstatus" class="input" x-model="linkStatus"><option value="active">{{ __('Suggested and accepted') }}</option><option value="suggested">{{ __('Suggested') }}</option><option value="accepted">{{ __('Accepted') }}</option><option value="dismissed">{{ __('Dismissed') }}</option><option value="all">{{ __('All') }}</option></select></div>
        </div>
    </div>
    <div class="table-scroll overflow-y-hidden border-t border-line">
        <table class="w-full min-w-[40rem] text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-4 py-3 text-left">{{ __('From page') }}</th><th scope="col" class="px-3 py-3 text-left">{{ __('To page') }}</th><th scope="col" class="px-3 py-3 text-left">{{ __('Anchor text') }}</th><th scope="col" class="px-3 py-3 text-right">{{ __('Relevance') }}</th><th scope="col" class="px-3 py-3 text-left">{{ __('Status') }}</th><th scope="col" class="w-12 px-3 py-3"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
            <tbody>
                <template x-for="l in lRows" :key="l.id">
                    <tr class="table-row align-top">
                        <td class="px-4 py-3"><span class="break-words font-medium text-ink" x-text="l.source_title"></span><span class="block break-all text-xs text-muted" x-text="l.source_url"></span><span class="mt-1 block text-xs text-muted" x-text="l.reason"></span><span class="mt-1 block text-xs text-warning" x-show="l.needs_insertion">{{ __('The anchor text is not in this page yet: add the phrase to the text first.') }}</span></td>
                        <td class="px-3 py-3"><span class="break-words font-medium text-ink" x-text="l.target_title"></span><span class="block break-all text-xs text-muted" x-text="l.target_url"></span></td>
                        <td class="px-3 py-3"><span class="rounded-md border border-line px-2 py-1 text-xs text-ink" x-text="l.anchor"></span></td>
                        <td class="px-3 py-3 text-right"><span class="badge" :class="confTone(l.relevance)" x-text="l.relevance + '%'"></span></td>
                        <td class="px-3 py-3"><span class="badge" :class="statusTone(l.status)" x-text="l.status === 'suggested' ? @js(__('Suggested')) : l.status === 'accepted' ? @js(__('Accepted')) : @js(__('Dismissed'))"></span></td>
                        <td class="px-3 py-3 text-right"><button type="button" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :aria-label="@js(__('Actions for link to')) + ' ' + l.target_title" aria-haspopup="menu" :aria-expanded="menu.open && menu.kind === 'link' && menu.id === l.id" @click="openMenu($event, 'link', l.id)"><x-icon name="dots" /></button></td>
                    </tr>
                </template>
                <tr class="table-row" x-show="lRows.length === 0"><td colspan="6" class="px-5 py-10 text-center text-muted"><span x-show="links.length === 0">{{ __('No link ideas yet. They appear after you generate recommendations for a crawled site.') }}</span><span x-show="links.length > 0">{{ __('No link ideas match this filter.') }}</span></td></tr>
            </tbody>
        </table>
    </div>
</div>
