{{-- Competitor drawer, content-gap dialog, add dialog, remove confirmation and the "needs the backend" dialog. All browser-only. --}}

{{-- Row action menu (three dots) for the Competitors, Keyword gaps and Content gaps tables. Fixed position: never clipped by the table scroll area. --}}
<div x-show="menu.open" x-cloak x-ref="menuPanel" @click.outside="closeMenu()" @keydown.escape.stop="closeMenu()" @scroll.capture.window="closeMenu()" @resize.window="closeMenu()"
     role="menu" aria-label="{{ __('Row actions') }}"
     class="fixed z-[56] w-56 rounded-xl border border-line bg-surface py-1.5 text-sm shadow-card"
     :style="'left:' + menu.x + 'px; top:' + menu.y + 'px;' + (menu.up ? 'transform: translateY(-100%);' : '')">
    @php($item = 'flex w-full items-center gap-3 px-3.5 py-2 text-left text-ink transition hover:bg-canvas focus:bg-canvas focus:outline-none disabled:cursor-not-allowed disabled:opacity-50')
    {{-- Competitor --}}
    <template x-if="menu.open && menu.kind === 'comp' && menuComp">
        <div>
            <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { openComp(menuComp.id); })"><x-icon name="eye" class="h-4 w-4 text-muted" />{{ __('View details') }}</button>
            <template x-if="canManage"><div>
                <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { toggleComp(menuComp); })"><span x-show="menuComp.status === 'active'"><x-icon name="minus-circle" class="h-4 w-4 text-muted" /></span><span x-show="menuComp.status !== 'active'"><x-icon name="check-circle" class="h-4 w-4 text-muted" /></span><span x-text="menuComp.status === 'active' ? @js(__('Switch off')) : @js(__('Switch on'))"></span></button>
                <div class="my-1 border-t border-line" role="separator"></div>
                <button type="button" role="menuitem" class="{{ $item }} text-danger" @click="act(function () { removeId = menuComp.id; })"><x-icon name="x" class="h-4 w-4" />{{ __('Remove competitor') }}</button></div></template>
            <p class="px-3.5 py-2 text-xs text-muted" x-show="!canManage">{{ __('Only owners and SEO managers can change competitors.') }}</p>
        </div>
    </template>
    {{-- Keyword gap and content gap --}}
    <template x-if="menu.open && (menu.kind === 'kg' || menu.kind === 'cg') && menuGap">
        <div>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="menu.kind === 'cg'" @click="act(function () { openGap(menuGap.id); })"><x-icon name="eye" class="h-4 w-4 text-muted" />{{ __('View details') }}</button>
            <template x-if="canManage"><div>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuGap.status === 'open'" @click="act(function () { setStatus(menuGap, 'planned'); })"><x-icon name="check-circle" class="h-4 w-4 text-muted" />{{ __('Plan') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuGap.status !== 'dismissed'" @click="act(function () { setStatus(menuGap, 'dismissed'); })"><x-icon name="minus-circle" class="h-4 w-4 text-muted" />{{ __('Dismiss') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuGap.status !== 'open'" @click="act(function () { setStatus(menuGap, 'open'); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Reopen') }}</button>
                <div class="my-1 border-t border-line" role="separator" x-show="menu.kind === 'kg'"></div>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menu.kind === 'kg'" @click="act(function () { notWired(@js(__('Create recommendation')), @js(__('Turning a gap into a recommendation needs the Module 7 backend and the recommendations module.'))); })"><x-icon name="arrow-right" class="h-4 w-4 text-muted" />{{ __('Create recommendation') }}<x-google.not-wired class="ml-auto" /></button></div></template>
            <p class="px-3.5 py-2 text-xs text-muted" x-show="!canManage && menu.kind === 'kg'">{{ __('Read-only: only owners and SEO managers can change gaps.') }}</p>
        </div>
    </template>
</div>

{{-- Competitor detail --}}
<div x-show="selectedComp" x-cloak class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="cd-title">
    <div class="absolute inset-0 bg-scrim" @click="compId = null"></div>
    <aside class="relative h-full w-full max-w-2xl overflow-y-auto bg-surface p-5 shadow-card sm:p-6">
        <template x-if="selectedComp">
            <div class="space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><h2 id="cd-title" class="break-words text-lg font-semibold text-ink" x-text="selectedComp.name"></h2>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span class="break-all" x-text="selectedComp.domain"></span><span class="badge" :class="selectedComp.status === 'active' ? 'badge-success' : 'badge-neutral'" x-text="selectedComp.status === 'active' ? @js(__('Active')) : @js(__('Switched off'))"></span><span class="badge badge-neutral" x-text="selectedComp.source === 'suggested' ? @js(__('Suggested')) : @js(__('Added by hand'))"></span></p></div>
                    <button type="button" class="rounded-lg p-1.5 text-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="compId = null" aria-label="{{ __('Close') }}"><x-icon name="x" /></button>
                </div>
                <p class="rounded-xl border border-line p-3 text-sm text-ink" x-show="selectedComp.note" x-text="selectedComp.note"></p>
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Pages found') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-ink" x-text="selectedComp.pages_found"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Keywords') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-ink" x-text="selectedComp.crawl === 'never' ? '—' : nf(selectedComp.keywords_found)"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Shared') }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-ink" x-text="selectedComp.crawl === 'never' ? '—' : nf(selectedComp.shared_keywords)"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Last crawled') }}</dt><dd class="mt-1 text-base font-bold text-ink" x-text="selectedComp.last_crawled ? fmtDate(selectedComp.last_crawled) : '—'"></dd></div>
                </dl>
                <div x-show="selectedComp.topics.length"><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Topics found') }}</h3>
                    <div class="flex flex-wrap gap-1.5"><template x-for="t in selectedComp.topics" :key="t"><span class="rounded-md border border-line px-2 py-1 text-xs text-ink" x-text="t"></span></template></div></div>
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Pages read (titles, headings and word count only)') }}</h3>
                    <div class="table-scroll overflow-y-hidden rounded-xl border border-line" x-show="selectedComp.pages.length"><table class="w-full min-w-[30rem] text-sm"><thead class="table-head"><tr><th scope="col" class="px-3 py-2.5 text-left">{{ __('Page') }}</th><th scope="col" class="px-3 py-2.5 text-right">{{ __('Words') }}</th><th scope="col" class="px-3 py-2.5 text-right">{{ __('Links') }}</th><th scope="col" class="px-3 py-2.5 text-left">{{ __('Schema') }}</th></tr></thead>
                        <tbody><template x-for="p in selectedComp.pages" :key="p.url"><tr class="table-row"><td class="px-3 py-2.5"><span class="break-words font-medium text-ink" x-text="p.title"></span><span class="block break-all text-xs text-muted" x-text="p.url"></span></td><td class="px-3 py-2.5 text-right tabular-nums" x-text="nf(p.words)"></td><td class="px-3 py-2.5 text-right tabular-nums" x-text="p.links"></td><td class="px-3 py-2.5 text-muted" x-text="p.schema"></td></tr></template></tbody></table></div>
                    <p class="rounded-xl border border-dashed border-line p-4 text-sm text-muted" x-show="!selectedComp.pages.length">{{ __('No pages have been read yet. The first crawl needs the backend.') }}</p></div>
                <div x-show="compGaps(selectedComp.id).length"><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Keywords it ranks for that you do not') }}</h3>
                    <ul class="space-y-1.5 text-sm"><template x-for="g in compGaps(selectedComp.id).slice(0, 6)" :key="g.id"><li class="flex items-center justify-between gap-2 rounded-lg border border-line px-3 py-2"><span class="break-words text-ink" x-text="g.keyword"></span><span class="shrink-0 text-xs tabular-nums text-muted" x-text="'#' + g.pos"></span></li></template></ul></div>
                <div class="flex flex-wrap gap-2" x-show="canManage">
                    <button type="button" class="btn-secondary" @click="toggleComp(selectedComp)" x-text="selectedComp.status === 'active' ? @js(__('Switch off')) : @js(__('Switch on'))"></button>
                    <span class="flex items-center gap-2"><button type="button" class="btn-secondary" @click="notWired(@js(__('Refresh crawl')), @js(__('A refresh re-crawls this competitor politely and is rate-limited. It needs the Module 7 backend.')))"><x-icon name="reset" class="h-5 w-5" />{{ __('Refresh crawl') }}</button><x-google.not-wired /></span>
                    <button type="button" class="btn-secondary text-danger" @click="removeId = selectedComp.id">{{ __('Remove') }}</button></div>
            </div>
        </template>
    </aside>
</div>

{{-- Content gap detail --}}
<div x-show="selectedGap" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="gd-title">
    <div class="absolute inset-0 bg-scrim" @click="gapId = null"></div>
    <div class="card relative max-h-[90vh] w-full max-w-2xl space-y-4 overflow-y-auto p-5 sm:p-6">
        <template x-if="selectedGap">
            <div class="space-y-4">
                <div class="flex items-start justify-between gap-3"><div class="min-w-0"><h2 id="gd-title" class="break-words text-lg font-semibold text-ink" x-text="selectedGap.topic"></h2>
                    <p class="mt-1 flex flex-wrap gap-2 text-xs"><span class="badge" :class="'badge-' + intentTone[selectedGap.intent]" x-text="data.intents[selectedGap.intent]"></span><span class="badge" :class="actionTone[selectedGap.action]" x-text="data.actions[selectedGap.action]"></span><span class="badge" :class="prioTone(selectedGap.score)" x-text="prio(selectedGap.score) + ' · ' + selectedGap.score"></span></p></div>
                    <button type="button" class="rounded-lg p-1.5 text-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="gapId = null" aria-label="{{ __('Close') }}"><x-icon name="x" /></button></div>
                <div class="rounded-xl border border-line p-4"><p class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Suggested page') }}</p>
                    <p class="mt-1 break-words font-semibold text-ink" x-text="selectedGap.title"></p><p class="break-all text-sm text-muted" x-text="selectedGap.slug"></p>
                    <p class="mt-1 text-sm text-muted"><span x-text="data.content_types[selectedGap.content_type]"></span> · {{ __('title proposal and slug are samples') }}</p></div>
                <div><p class="mb-1 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Similarity to your closest page') }}</p>
                    <div class="flex items-center gap-3"><div class="h-2 flex-1 overflow-hidden rounded-full bg-canvas" role="presentation"><div class="h-full rounded-full" :class="selectedGap.similarity < data.meta.gap_similarity_threshold ? 'bg-danger' : 'bg-warning'" :style="'width:' + Math.round(selectedGap.similarity * 100) + '%'"></div></div><span class="text-sm font-semibold tabular-nums text-ink" x-text="Math.round(selectedGap.similarity * 100) + '%'"></span></div>
                    <p class="mt-1 break-all text-xs text-muted" x-text="selectedGap.our_page ? @js(__('Closest page')) + ': ' + selectedGap.our_page : @js(__('No similar page on your site.'))"></p></div>
                <div><p class="mb-1 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Covered by') }} (<span x-text="selectedGap.related_pages"></span> {{ __('related pages') }})</p>
                    <div class="flex flex-wrap gap-1.5"><template x-for="id in gapComps(selectedGap)" :key="id"><span class="rounded-md border border-line px-2 py-1 text-xs text-ink" x-text="compName(id)"></span></template></div></div>
                <div><p class="mb-1 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Subtopics to cover') }}</p>
                    <ul class="list-inside list-disc text-sm text-ink"><template x-for="s in selectedGap.missing" :key="s"><li x-text="s"></li></template></ul></div>
                <div class="flex flex-wrap justify-end gap-2">
                    <template x-if="canManage"><span class="flex flex-wrap gap-2">
                        <button type="button" class="btn-secondary" x-show="selectedGap.status === 'open'" @click="setStatus(selectedGap, 'planned')">{{ __('Plan') }}</button>
                        <button type="button" class="btn-secondary" x-show="selectedGap.status !== 'dismissed'" @click="setStatus(selectedGap, 'dismissed')">{{ __('Dismiss') }}</button>
                        <button type="button" class="btn-secondary" x-show="selectedGap.status !== 'open'" @click="setStatus(selectedGap, 'open')">{{ __('Reopen') }}</button>
                        <button type="button" class="btn-primary" @click="notWired(@js(__('Create recommendation')), @js(__('Turning a gap into a recommendation (and later a content brief) needs the Module 7 backend.')))">{{ __('Create recommendation') }}</button></span></template>
                    <button type="button" class="btn-secondary" @click="gapId = null">{{ __('Close') }}</button></div>
            </div>
        </template>
    </div>
</div>

{{-- Add competitor --}}
<div x-show="addOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="add-title">
    <div class="absolute inset-0 bg-scrim" @click="addOpen = false"></div>
    <form class="card relative w-full max-w-md space-y-4 p-6" @submit.prevent="addComp()" novalidate>
        <h2 id="add-title" class="text-base font-semibold text-ink">{{ __('Add a competitor') }}</h2>
        <p class="text-sm text-muted">{{ __('Enter the competitor website. We only read public pages, obey robots.txt and never log in.') }}</p>
        <div><label for="add-domain" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Website domain') }}</label><input id="add-domain" type="text" class="input" x-model="addDomain" placeholder="competitor.com" autocomplete="off" :aria-invalid="addError ? 'true' : 'false'" aria-describedby="add-error"></div>
        <div><label for="add-name" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Display name (optional)') }}</label><input id="add-name" type="text" class="input" x-model="addName" maxlength="60" autocomplete="off"></div>
        <p id="add-error" class="text-sm text-danger" x-show="addError" x-text="addError" role="alert"></p>
        <p class="text-xs text-muted">{{ __('Plan limit') }}: <span x-text="visComps.length"></span> / <span x-text="data.meta.plan_limit"></span></p>
        <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" @click="addOpen = false">{{ __('Cancel') }}</button><button type="submit" class="btn-primary">{{ __('Add competitor') }}</button></div>
    </form>
</div>

{{-- Remove confirmation --}}
<div x-show="removeId !== null" x-cloak class="fixed inset-0 z-[52] flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-labelledby="rm-title">
    <div class="absolute inset-0 bg-scrim" @click="removeId = null"></div>
    <div class="card relative w-full max-w-md space-y-3 p-6">
        <h2 id="rm-title" class="text-base font-semibold text-ink">{{ __('Remove this competitor?') }}</h2>
        <p class="text-sm text-muted"><span class="font-medium text-ink" x-text="removeId !== null ? compName(removeId) : ''"></span> {{ __('and the gaps found only through it will disappear from these lists.') }}</p>
        <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" @click="removeId = null">{{ __('Cancel') }}</button><button type="button" class="btn-primary" @click="removeComp()">{{ __('Remove') }}</button></div>
    </div>
</div>

{{-- Needs the backend --}}
<div x-show="unwired" x-cloak class="fixed inset-0 z-[55] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="unwired-title">
    <div class="absolute inset-0 bg-scrim" @click="unwired = null"></div>
    <div class="card relative w-full max-w-md space-y-3 p-6">
        <div class="flex items-center gap-2"><x-google.not-wired />
            <h2 id="unwired-title" class="text-base font-semibold text-ink"><span x-text="unwired?.action"></span>: {{ __('not available yet') }}</h2></div>
        <p class="text-sm text-muted">{{ __('This button needs the Module 7 backend, which has not been built. Nothing was changed.') }}</p>
        <p class="text-sm text-muted" x-show="unwired?.detail" x-text="unwired?.detail"></p>
        <div class="flex justify-end"><button type="button" class="btn-primary" @click="unwired = null">{{ __('Understood') }}</button></div>
    </div>
</div>
