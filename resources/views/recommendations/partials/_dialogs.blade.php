{{-- Row action menu, recommendation detail drawer and the "comes with a later module" dialog. --}}

<div x-show="menu.open" x-cloak x-ref="menuPanel" @click.outside="closeMenu()" @keydown.escape.stop="closeMenu()" @scroll.capture.window="closeMenu()" @resize.window="closeMenu()"
     role="menu" aria-label="{{ __('Row actions') }}"
     class="fixed z-[56] w-56 rounded-xl border border-line bg-surface py-1.5 text-sm shadow-card"
     :style="'left:' + menu.x + 'px; top:' + menu.y + 'px;' + (menu.up ? 'transform: translateY(-100%);' : '')">
    @php($item = 'flex w-full items-center gap-3 px-3.5 py-2 text-left text-ink transition hover:bg-canvas focus:bg-canvas focus:outline-none disabled:cursor-not-allowed disabled:opacity-50')
    {{-- Recommendation --}}
    <template x-if="menu.open && menu.kind === 'rec' && menuRec">
        <div>
            <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { recId = menuRec.id; })"><x-icon name="eye" class="h-4 w-4 text-muted" />{{ __('View details') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { copyRec(menuRec); })"><x-icon name="document" class="h-4 w-4 text-muted" />{{ __('Copy as text') }}</button>
            <template x-if="canManage"><div>
                <div class="my-1 border-t border-line" role="separator"></div>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuRec.status === 'new'" @click="act(function () { setRec(menuRec, 'accepted'); })"><x-icon name="check-circle" class="h-4 w-4 text-muted" />{{ __('Accept') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuRec.status === 'new' || menuRec.status === 'accepted'" @click="act(function () { setRec(menuRec, 'done'); })"><x-icon name="check" class="h-4 w-4 text-muted" />{{ __('Mark as done') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuRec.status !== 'dismissed' && menuRec.status !== 'done'" @click="act(function () { setRec(menuRec, 'dismissed'); })"><x-icon name="minus-circle" class="h-4 w-4 text-muted" />{{ __('Dismiss') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuRec.status === 'dismissed' || menuRec.status === 'done'" @click="act(function () { setRec(menuRec, 'new'); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Reopen') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" :disabled="running || aiOff" @click="act(function () { regenerate(menuRec); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Regenerate advice') }}</button>
                <div class="my-1 border-t border-line" role="separator"></div>
                <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { sendToActions(menuRec); })"><x-icon name="arrow-right" class="h-4 w-4 text-muted" />{{ __('Send to Action Center') }}</button></div></template>
            <p class="px-3.5 py-2 text-xs text-muted" x-show="!canManage">{{ __('Read-only: only owners and SEO managers can change recommendations.') }}</p>
        </div>
    </template>
    {{-- Internal link idea --}}
    <template x-if="menu.open && menu.kind === 'link' && menuLink">
        <div>
            <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { copy(linkSnippet(menuLink), @js(__('Link HTML copied.'))); })"><x-icon name="link" class="h-4 w-4 text-muted" />{{ __('Copy link HTML') }}</button>
            <template x-if="canManage"><div>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuLink.status === 'suggested'" @click="act(function () { setLink(menuLink, 'accepted'); })"><x-icon name="check-circle" class="h-4 w-4 text-muted" />{{ __('Accept') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuLink.status !== 'dismissed'" @click="act(function () { setLink(menuLink, 'dismissed'); })"><x-icon name="minus-circle" class="h-4 w-4 text-muted" />{{ __('Dismiss') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuLink.status !== 'suggested'" @click="act(function () { setLink(menuLink, 'suggested'); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Reopen') }}</button>
                <div class="my-1 border-t border-line" role="separator"></div>
                <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { notWired(@js(__('Add link to page')), @js(__('Publishing the link to your website needs the execution module (Module 10) and your approval.'))); })"><x-icon name="arrow-right" class="h-4 w-4 text-muted" />{{ __('Add link to page') }}<x-google.not-wired class="ml-auto" :what="__('Comes with the execution module (Module 10)')" /></button></div></template>
            <p class="px-3.5 py-2 text-xs text-muted" x-show="!canManage">{{ __('Read-only: only owners and SEO managers can decide on link ideas.') }}</p>
        </div>
    </template>
    {{-- Search intent --}}
    <template x-if="menu.open && menu.kind === 'intent' && menuIntent">
        <div>
            <template x-if="canManage"><div>
                <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { chooseIntent(menuIntent, menuIntent.ai); })"><x-icon name="check-circle" class="h-4 w-4 text-muted" />{{ __('Accept the AI label') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { chooseIntent(menuIntent, menuIntent.rule); })"><x-icon name="check" class="h-4 w-4 text-muted" />{{ __('Keep the rule-based label') }}</button>
                <button type="button" role="menuitem" class="{{ $item }}" x-show="menuIntent.final" @click="act(function () { chooseIntent(menuIntent, ''); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Clear decision') }}</button></div></template>
            <p class="px-3.5 py-2 text-xs text-muted" x-show="!canManage">{{ __('Read-only: only owners and SEO managers can set the final intent.') }}</p>
            <p class="px-3.5 py-2 text-xs text-muted" x-show="canManage">{{ __('Or pick any intent in the Final intent column.') }}</p>
        </div>
    </template>
</div>

{{-- Recommendation detail --}}
<div x-show="selectedRec" x-cloak class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="rd-title">
    <div class="absolute inset-0 bg-scrim" @click="recId = null"></div>
    <aside class="relative h-full w-full max-w-2xl overflow-y-auto bg-surface p-5 shadow-card sm:p-6">
        <template x-if="selectedRec">
            <div class="space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><h2 id="rd-title" class="break-words text-lg font-semibold text-ink" x-text="selectedRec.title"></h2>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span class="badge" :class="prioTone(selectedRec.priority)" x-text="label('priorities', selectedRec.priority) + ' ' + @js(__('priority'))"></span><span class="badge" :class="statusTone(selectedRec.status)" x-text="label('statuses', selectedRec.status)"></span><span class="badge" :class="selectedRec.ai ? 'badge-info' : 'badge-neutral'" x-text="selectedRec.ai ? @js(__('AI suggestion — review before approving')) : @js(__('Rule-based advice'))"></span><span class="break-all" x-text="selectedRec.url"></span></p></div>
                    <button type="button" class="rounded-lg p-1.5 text-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="recId = null" aria-label="{{ __('Close') }}"><x-icon name="x" /></button>
                </div>
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Impact') }}</dt><dd class="mt-1 font-bold text-ink" x-text="label('levels', selectedRec.impact)"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Effort') }}</dt><dd class="mt-1 font-bold text-ink" x-text="label('levels', selectedRec.effort)"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Confidence') }}</dt><dd class="mt-1 font-bold tabular-nums text-ink" x-text="selectedRec.confidence + '%'"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Source') }}</dt><dd class="mt-1 text-sm font-bold text-ink" x-text="label('sources', selectedRec.source)"></dd></div>
                </dl>
                <div><h3 class="mb-1 text-sm font-semibold text-ink">{{ __('The problem') }}</h3><p class="text-sm text-ink" x-text="selectedRec.problem"></p></div>
                <div><h3 class="mb-1 text-sm font-semibold text-ink">{{ __('Why it matters') }}</h3><p class="text-sm text-ink" x-text="selectedRec.why"></p></div>
                <div>
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="flex items-center gap-2 text-sm font-semibold text-ink">{{ __('What to do') }}<span class="badge badge-neutral" x-show="selectedRec.edited" x-text="@js(__('Edited')) + (selectedRec.edited_at ? ' · ' + selectedRec.edited_at : '')"></span></h3>
                        <span class="flex gap-2" x-show="canEdit && !adviceEdit">
                            <button type="button" class="btn-secondary" @click="startAdviceEdit(selectedRec)">{{ __('Edit advice') }}</button>
                            <button type="button" class="btn-secondary" x-show="selectedRec.edited" :disabled="pending" @click="restoreAdvice(selectedRec)">{{ __('Restore original') }}</button></span></div>
                    <template x-if="!adviceEdit || adviceEdit.id !== selectedRec.id"><div class="space-y-2">
                        <p class="break-words text-sm text-ink" x-show="selectedRec.edited && selectedRec.advice" x-text="selectedRec.advice"></p>
                        <ol class="list-inside list-decimal space-y-1.5 text-sm text-ink"><template x-for="(s, i) in selectedRec.steps" :key="i"><li class="break-words" x-text="s"></li></template></ol>
                        <details class="rounded-lg border border-line px-3 py-2 text-sm" x-show="selectedRec.edited && selectedRec.original"><summary class="cursor-pointer text-muted">{{ __('Original advice written by the system') }}</summary>
                            <p class="mt-2 break-words text-ink" x-show="selectedRec.original && selectedRec.original.recommendation" x-text="selectedRec.original && selectedRec.original.recommendation"></p>
                            <ol class="mt-1 list-inside list-decimal space-y-1 text-muted"><template x-for="(s, i) in ((selectedRec.original && selectedRec.original.steps) || [])" :key="i"><li class="break-words" x-text="s"></li></template></ol></details></div></template>
                    <template x-if="adviceEdit && adviceEdit.id === selectedRec.id"><form class="space-y-3" @submit.prevent="saveAdvice()" novalidate>
                        <div><label for="ad-text" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Advice') }}</label>
                            <textarea id="ad-text" class="input min-h-[5rem]" rows="3" maxlength="1500" x-model="adviceEdit.text" :aria-invalid="adviceEdit.error ? 'true' : 'false'" aria-describedby="ad-err"></textarea></div>
                        <div><label for="ad-steps" class="mb-1.5 block text-sm font-medium text-ink">{{ __('Steps (one per line)') }}</label>
                            <textarea id="ad-steps" class="input min-h-[7rem]" rows="5" x-model="adviceEdit.steps"></textarea>
                            <p class="mt-1 text-xs text-muted">{{ __('The original text is kept. Evidence, priority and risk do not change.') }}</p></div>
                        <p id="ad-err" class="text-sm text-danger" x-show="adviceEdit.error" x-text="adviceEdit.error" role="alert"></p>
                        <div class="flex justify-end gap-2"><button type="button" class="btn-secondary" @click="adviceEdit = null">{{ __('Cancel') }}</button><button type="submit" class="btn-primary" :disabled="pending">{{ __('Save advice') }}</button></div></form></template>
                </div>
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Evidence used') }}</h3>
                    <ul class="space-y-1.5 text-sm"><template x-for="(e, i) in selectedRec.evidence_items" :key="i"><li class="break-words rounded-lg border border-line px-3 py-2 text-ink">
                        <a class="break-all text-action underline underline-offset-2 hover:no-underline focus:outline-none focus-visible:ring-2 focus-visible:ring-action" x-show="e.href" :href="e.href" x-text="e.text"></a><span x-show="!e.href" x-text="e.text"></span></li></template></ul>
                    <div class="mt-3 flex flex-wrap items-center gap-2" x-show="selectedRec.sources.length"><span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Sources') }}</span>
                        <template x-for="(src, i) in selectedRec.sources" :key="i"><a class="badge badge-info break-all underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :href="src.href" x-text="src.label"></a></template></div>
                    <p class="mt-2 text-xs text-muted">{{ __('Only data that already exists in this app is used. AI answers that cannot be matched to this evidence are rejected and replaced by rule-based advice.') }}</p></div>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn-secondary" @click="copyRec(selectedRec)">{{ __('Copy as text') }}</button>
                    <template x-if="canManage"><span class="flex flex-wrap gap-2">
                        <button type="button" class="btn-secondary" x-show="selectedRec.status === 'new'" @click="setRec(selectedRec, 'accepted')">{{ __('Accept') }}</button>
                        <button type="button" class="btn-secondary" x-show="selectedRec.status === 'new' || selectedRec.status === 'accepted'" @click="setRec(selectedRec, 'done')">{{ __('Mark as done') }}</button>
                        <button type="button" class="btn-secondary" x-show="selectedRec.status !== 'dismissed' && selectedRec.status !== 'done'" @click="setRec(selectedRec, 'dismissed')">{{ __('Dismiss') }}</button>
                        <button type="button" class="btn-secondary" x-show="selectedRec.status === 'dismissed' || selectedRec.status === 'done'" @click="setRec(selectedRec, 'new')">{{ __('Reopen') }}</button>
                        <button type="button" class="btn-primary" x-show="!selectedRec.action" @click="sendToActions(selectedRec)" :disabled="pending || selectedRec.status === 'dismissed'">{{ __('Send to Action Center') }}</button></span></template>
                    <a class="btn-primary" x-show="selectedRec.action" :href="selectedRec.action && selectedRec.action.href" x-text="@js(__('Open in Action Center'))"></a>
                    <button type="button" class="btn-secondary" @click="recId = null">{{ __('Close') }}</button></div>
            </div>
        </template>
    </aside>
</div>

{{-- Comes with a later module --}}
<div x-show="unwired" x-cloak class="fixed inset-0 z-[55] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="unwired-title">
    <div class="absolute inset-0 bg-scrim" @click="unwired = null"></div>
    <div class="card relative w-full max-w-md space-y-3 p-6">
        <div class="flex items-center gap-2"><x-google.not-wired />
            <h2 id="unwired-title" class="text-base font-semibold text-ink"><span x-text="unwired?.action"></span>: {{ __('not available yet') }}</h2></div>
        <p class="text-sm text-muted">{{ __('This step needs a later module. Nothing was changed.') }}</p>
        <p class="text-sm text-muted" x-show="unwired?.detail" x-text="unwired?.detail"></p>
        <div class="flex justify-end"><button type="button" class="btn-primary" @click="unwired = null">{{ __('Understood') }}</button></div>
    </div>
</div>
