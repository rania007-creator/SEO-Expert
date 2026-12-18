{{-- Competitors (M7.2/M7.7): list, add, enable/disable, remove, suggestions, detail. --}}
<div class="space-y-6">
    <div class="card overflow-hidden">
        <div class="space-y-4 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0 basis-full sm:basis-80 sm:flex-none"><label for="cq" class="sr-only">{{ __('Search competitors') }}</label><x-text-input id="cq" icon="search" x-model="cq" :placeholder="__('Search name or domain')" class="w-full" /></div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-muted"><span class="font-semibold text-ink tabular-nums" x-text="visComps.length"></span> / <span x-text="data.meta.plan_limit"></span> {{ __('competitors on your plan') }}</span>
                    <button type="button" class="btn-primary" x-show="canManage" @click="openAdd()"><x-icon name="plus" class="h-5 w-5" />{{ __('Add competitor') }}</button>
                    <button type="button" class="btn-secondary" x-show="canManage" :disabled="saving || busy" @click="refreshAll()"><x-icon name="reset" class="h-5 w-5" />{{ __('Refresh all') }}</button>
                </div>
            </div>
            <p class="text-xs text-danger" x-show="comps.some(function (c) { return c.note && c.crawl === 'failed'; })" x-text="comps.filter(function (c) { return c.note && c.crawl === 'failed'; }).map(function (c) { return c.name + ': ' + c.note; }).join(' ')"></p>
            <p class="text-xs text-muted" x-show="!canManage">{{ __('You can view competitors. Only owners and SEO managers can add, switch off or remove them.') }}</p>
        </div>

        <div class="table-scroll overflow-y-hidden border-t border-line">
            <table class="w-full text-sm">
                <thead class="table-head"><tr><th scope="col" class="min-w-[13rem] px-3 py-3.5 text-left">{{ __('Competitor') }}</th><th scope="col" class="min-w-[8.5rem] whitespace-nowrap px-3 py-3.5 text-left">{{ __('Source') }}</th><th scope="col" class="min-w-[11rem] px-3 py-3.5 text-left">{{ __('Status') }}</th><th scope="col" class="min-w-[8rem] whitespace-nowrap px-3 py-3.5 text-left">{{ __('Last crawled') }}</th><th scope="col" class="min-w-[6rem] px-3 py-3.5 text-right">{{ __('Pages found') }}</th><th scope="col" class="min-w-[6rem] px-3 py-3.5 text-right">{{ __('Keywords') }}</th><th scope="col" class="w-14 min-w-[3.75rem] px-2 py-3.5 text-center"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
                <tbody>
                    <template x-for="c in compRows" :key="c.id">
                        <tr class="table-row align-middle transition hover:bg-canvas" :class="c.status === 'disabled' ? 'opacity-70' : ''">
                            <td class="min-w-[11rem] max-w-xs px-3 py-3"><button type="button" class="text-left font-medium text-ink hover:text-action focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="openComp(c.id)"><span x-text="c.name"></span></button><span class="block break-words text-xs text-muted" x-text="c.domain"></span></td>
                            <td class="px-3 py-3"><span class="badge badge-neutral whitespace-nowrap" x-text="c.source === 'suggested' ? @js(__('Suggested')) : @js(__('Added by hand'))"></span></td>
                            <td class="px-3 py-3"><span class="flex flex-wrap gap-1.5"><span class="badge whitespace-nowrap" :class="c.status === 'active' ? 'badge-success' : 'badge-neutral'" x-text="c.status === 'active' ? @js(__('Active')) : @js(__('Switched off'))"></span>
                                <span class="badge badge-warning whitespace-nowrap" x-show="c.crawl === 'blocked'">{{ __('Blocked by robots.txt') }}</span><span class="badge badge-info whitespace-nowrap" x-show="c.crawl === 'never'">{{ __('Not crawled yet') }}</span><span class="badge badge-info whitespace-nowrap" x-show="c.crawl === 'queued' || c.crawl === 'running'">{{ __('Reading…') }}</span><span class="badge badge-danger whitespace-nowrap" x-show="c.crawl === 'failed'">{{ __('Crawl failed') }}</span></span></td>
                            <td class="whitespace-nowrap px-3 py-3 text-muted" x-text="c.last_crawled ? fmtDate(c.last_crawled) : '—'"></td>
                            <td class="px-3 py-3 text-right tabular-nums text-ink" x-text="c.pages_found"></td>
                            <td class="px-3 py-3 text-right tabular-nums text-ink" x-text="nf(c.keywords_found)"></td>
                            <td class="w-14 px-2 py-3 text-center"><button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-surface text-muted transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-haspopup="menu" :aria-expanded="(menu.open && menu.kind === 'comp' && menu.id === c.id) ? 'true' : 'false'" :aria-label="@js(__('Actions for')) + ' ' + c.name" @click.stop="openMenu($event, 'comp', c.id)"><x-icon name="dots" class="h-5 w-5" /></button></td>
                        </tr>
                    </template>
                    <tr class="table-row" x-show="compRows.length === 0"><td colspan="7" class="px-5 py-10 text-center text-muted"><span x-show="visComps.length === 0">{{ __('No competitors yet.') }}</span><span x-show="visComps.length > 0">{{ __('No competitor matches your search.') }}</span></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <x-crawls.panel tone="info" icon="globe" :title="__('Suggested Competitors')" :subtitle="__('Sites that rank for many of the same keywords as you.')">
        <div x-show="!hasProvider" class="rounded-xl border border-dashed border-line p-4 text-sm text-muted">{{ __('Suggestions need a keyword-data provider (such as Semrush or Ahrefs). None is connected, so nothing is guessed. You can still add competitors by hand.') }}
            <a href="{{ route('keywords.index', $project) }}" class="ml-1 font-semibold text-action hover:underline">{{ __('Connect a provider') }}</a></div>
        <ul class="space-y-2" x-show="hasProvider">
            <template x-for="s in suggestions" :key="s.id">
                <li class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface px-3 py-3">
                    <span class="min-w-0"><span class="font-medium text-ink" x-text="s.name"></span> <span class="break-all text-xs text-muted" x-text="s.domain"></span>
                        <span class="block text-xs text-muted"><span x-text="nf(s.shared_keywords)"></span> {{ __('shared keywords') }}<template x-if="s.overlap !== null"> · <span><span x-text="s.overlap"></span>% {{ __('overlap') }}</span></template></span></span>
                    <span class="flex gap-2" x-show="canManage"><button type="button" class="btn-primary" @click="acceptSuggestion(s)">{{ __('Accept') }}</button><button type="button" class="btn-secondary" @click="dismissSuggestion(s)">{{ __('Dismiss') }}</button></span>
                </li>
            </template>
            <li class="py-3 text-center text-muted" x-show="suggestions.length === 0">{{ __('No more suggestions.') }}</li>
        </ul>
    </x-crawls.panel>
</div>
