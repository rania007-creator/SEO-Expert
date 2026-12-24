{{-- Row action menu, action detail drawer, decision dialogs (approve, reject, edit, schedule, assign, complete, retry, bulk). Every button calls the server. --}}

{{-- Row menu: shows only what the preview role may do with this action in its current status. --}}
<div x-show="menu.open" x-cloak x-ref="menuPanel" @click.outside="menu.open = false" @keydown.escape.stop="menu.open = false" @scroll.capture.window="menu.open = false" @resize.window="menu.open = false"
     role="menu" aria-label="{{ __('Row actions') }}"
     class="fixed z-[56] w-56 rounded-xl border border-line bg-surface py-1.5 text-sm shadow-card"
     :style="'left:' + menu.x + 'px; top:' + menu.y + 'px;' + (menu.up ? 'transform: translateY(-100%);' : '')">
    @php($item = 'flex w-full items-center gap-3 px-3.5 py-2 text-left text-ink transition hover:bg-canvas focus:bg-canvas focus:outline-none disabled:cursor-not-allowed disabled:opacity-50')
    <template x-if="menuItem">
        <div>
            <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { detailId = menuItem.id; })"><x-icon name="eye" class="h-4 w-4 text-muted" />{{ __('Review') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" @click="act(function () { copyAction(menuItem); })"><x-icon name="document" class="h-4 w-4 text-muted" />{{ __('Copy as text') }}</button>
            <div class="my-1 border-t border-line" role="separator" x-show="anyAction(menuItem)"></div>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'submit')" @click="act(function () { submitApproval(menuItem); })"><x-icon name="arrow-right" class="h-4 w-4 text-muted" />{{ __('Send for approval') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'approve')" @click="act(function () { openModal('approve', menuItem); })"><x-icon name="check-circle" class="h-4 w-4 text-muted" />{{ __('Approve') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'reject')" @click="act(function () { openModal('reject', menuItem); })"><x-icon name="minus-circle" class="h-4 w-4 text-muted" />{{ __('Reject') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'schedule')" @click="act(function () { openModal('schedule', menuItem); })"><x-icon name="bell" class="h-4 w-4 text-muted" />{{ __('Schedule') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'unschedule')" @click="act(function () { unschedule(menuItem); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Remove schedule') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'edit')" @click="act(function () { openModal('edit', menuItem); })"><x-icon name="pencil" class="h-4 w-4 text-muted" />{{ __('Edit proposed value') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'assign')" @click="act(function () { openModal('assign', menuItem); })"><x-icon name="user" class="h-4 w-4 text-muted" />{{ __('Assign') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'complete')" @click="act(function () { openModal('complete', menuItem); })"><x-icon name="check" class="h-4 w-4 text-muted" />{{ __('Mark as completed') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'reopen')" @click="act(function () { reopen(menuItem); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Reopen') }}</button>
            <button type="button" role="menuitem" class="{{ $item }}" x-show="can(menuItem, 'retry')" @click="act(function () { openModal('retry', menuItem); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Retry') }}</button>
            <p class="px-3.5 py-2 text-xs text-muted" x-show="!anyAction(menuItem)" x-text="canEdit ? @js(__('No changes are possible in this status.')) : @js(__('Read-only: viewers cannot change actions.'))"></p>
        </div>
    </template>
</div>

{{-- Action detail: current vs proposed side by side, reason and evidence, timeline, comments, buttons by role and status. --}}
<div x-show="sel1" x-cloak class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="ad-title">
    <div class="absolute inset-0 bg-scrim" @click="detailId = null"></div>
    <aside class="relative h-full w-full max-w-3xl overflow-y-auto bg-surface p-5 shadow-card sm:p-6">
        <template x-if="sel1">
            <div class="space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><h2 id="ad-title" class="break-words text-lg font-semibold text-ink" x-text="sel1.title"></h2>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span class="badge" :class="statusTone(sel1.status)" x-text="label('statuses', sel1.status)"></span><span class="badge" :class="riskTone(sel1.risk)" x-text="label('risks', sel1.risk)"></span><span class="badge" :class="prioTone(sel1.priority)" x-text="label('priorities', sel1.priority) + ' ' + @js(__('priority'))"></span>
                            <span class="badge badge-info" x-show="sel1.ai && !sel1.edited">{{ __('AI suggestion — review') }}</span><span class="badge badge-warning" x-show="sel1.value_source === 'rule' && !sel1.edited">{{ __('Generated suggestion — review') }}</span><span class="badge badge-neutral" x-show="sel1.edited">{{ __('Edited by a person') }}</span></p></div>
                    <button type="button" class="rounded-lg p-1.5 text-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="detailId = null" aria-label="{{ __('Close') }}"><x-icon name="x" /></button>
                </div>

                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Type') }}</dt><dd class="mt-1 text-sm font-bold text-ink" x-text="typeLabel(sel1.type)"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Page') }}</dt><dd class="mt-1 break-all text-sm font-bold text-ink" x-text="sel1.page"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Element') }}</dt><dd class="mt-1 break-all text-sm font-bold text-ink" x-text="sel1.element"></dd></div>
                    <div class="rounded-xl border border-line p-3"><dt class="text-xs uppercase tracking-wider text-muted">{{ __('Assignee') }}</dt><dd class="mt-1 text-sm font-bold text-ink" x-text="person(sel1.assignee)"></dd></div>
                </dl>

                <x-crawls.panel tone="warning" icon="exclamation" :title="__('This is a high-risk change')" :subtitle="__('It can change what search engines see. Approving needs a second confirmation, and it can never be approved in bulk.')" x-show="sel1.risk === 'high'" />
                <x-crawls.panel tone="danger" icon="exclamation" :title="__('The last attempt failed')" x-show="sel1.status === 'failed'"><p class="text-ink" x-text="sel1.error"></p><p class="mt-1 text-xs text-muted" x-text="@js(__('Attempts used')) + ': ' + sel1.attempts + ' / ' + sel1.max_attempts"></p></x-crawls.panel>
                <x-crawls.panel tone="info" icon="link" :title="__('Waiting for a website integration')" :subtitle="__('This action is approved, but nothing can be applied until a website integration is connected (Module 10).')" x-show="sel1.status === 'approved' && !sel1.manual && !data.meta.integration" />
                <x-crawls.panel tone="info" icon="bell" :title="__('Execution note')" x-show="sel1.execution_message && sel1.status !== 'completed'"><p class="text-ink" x-text="sel1.execution_message"></p></x-crawls.panel>
                <x-crawls.panel tone="success" icon="check-circle" :title="__('Applied and verified')" x-show="sel1.status === 'completed' && sel1.verification && sel1.verification.status === 'verified'"><p class="text-ink" x-text="sel1.verification && sel1.verification.note"></p></x-crawls.panel>
                <x-crawls.panel tone="warning" icon="exclamation" :title="__('Applied, but not verified')" x-show="sel1.status === 'completed' && sel1.verification && sel1.verification.status === 'inconclusive'"><p class="text-ink" x-text="sel1.verification && sel1.verification.note"></p></x-crawls.panel>
                {{-- Module 11: verification over time --}}
                <x-crawls.panel tone="info" icon="bell" :title="__('Waiting for proof on the live page')" x-show="sel1.status === 'completed' && sel1.verification && sel1.verification.status === 'pending'"><p class="text-ink" x-text="sel1.verification && sel1.verification.note"></p></x-crawls.panel>
                <x-crawls.panel tone="danger" icon="exclamation" :title="__('Change not visible on the website')" x-show="sel1.status === 'completed' && sel1.verification && sel1.verification.status === 'failed'"><p class="text-ink" x-text="sel1.verification && sel1.verification.note"></p><p class="mt-1 text-xs text-muted">{{ __('Clear the website or CDN cache, then use "Re-check now". If the change should not stay, roll it back.') }}</p></x-crawls.panel>
                <x-crawls.panel tone="danger" icon="exclamation" :title="__('The change was undone on the website')" x-show="sel1.status === 'completed' && !sel1.rolled_back_at && sel1.verification && sel1.verification.status === 'reverted'"><p class="text-ink" x-text="sel1.verification && sel1.verification.note"></p></x-crawls.panel>
                <x-crawls.panel tone="neutral" icon="minus-circle" :title="__('Rejected')" x-show="sel1.status === 'rejected'"><p class="text-ink" x-text="sel1.reject_reason"></p></x-crawls.panel>
                <x-crawls.panel tone="info" icon="bell" :title="__('Scheduled')" x-show="sel1.status === 'scheduled'"><p class="text-ink" x-text="@js(__('Planned for')) + ' ' + fmt(sel1.scheduled_at) + ' (' + @js(__('your local time')) + ')' + (data.meta.integration ? '.' : '. ' + @js(__('It will not run until an integration is connected.')))"></p></x-crawls.panel>

                {{-- Current vs proposed, with the differences marked --}}
                <div>
                    <h3 class="mb-2 text-sm font-semibold text-ink">{{ __('What will change') }}</h3>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div class="rounded-xl border border-line p-3"><p class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Current value') }}</p>
                            <p class="whitespace-pre-wrap break-words font-mono text-sm text-ink"><template x-if="!sel1.current"><span class="italic text-muted" x-text="sel1.current_known ? @js(__('(empty)')) : @js(__('(not known: this page was not in the crawl)'))"></span></template><template x-for="(p, i) in diff(sel1).cur" :key="i"><span :class="p.c ? 'rounded bg-danger/15 text-danger line-through' : ''" x-text="p.t"></span></template></p></div>
                        <div class="rounded-xl border border-line p-3"><p class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Proposed value') }}</p>
                            <p class="whitespace-pre-wrap break-words font-mono text-sm text-ink"><template x-for="(p, i) in diff(sel1).pro" :key="i"><span :class="p.c ? 'rounded bg-success/15 font-semibold text-success' : ''" x-text="p.t"></span></template></p>
                            <p class="mt-2 text-xs text-muted" x-show="lenNote(sel1)" x-text="lenNote(sel1)"></p></div>
                    </div>
                    <p class="mt-2 text-xs text-muted" x-show="sel1.ai && !sel1.edited">{{ __('The proposed value was suggested by the AI. Review it before you approve.') }}</p>
                    <p class="mt-2 text-xs text-muted" x-show="sel1.value_note && !sel1.edited && !sel1.ai" x-text="sel1.value_note"></p>
                    <p class="mt-1 text-xs text-muted" x-show="!sel1.current_known && !sel1.current && sel1.status !== 'completed'">{{ __('The original value is read from the live page just before it is changed and stored for rollback.') }}</p>
                </div>

                <div><h3 class="mb-1 text-sm font-semibold text-ink">{{ __('Why') }}</h3><p class="text-sm text-ink" x-text="sel1.reason"></p></div>
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Evidence') }}</h3>
                    <ul class="space-y-1.5 text-sm"><template x-for="e in sel1.evidence" :key="e"><li class="rounded-lg border border-line px-3 py-2 text-ink" x-text="e"></li></template></ul>
                    <p class="mt-2 text-xs text-muted">{{ __('From') }} <span class="font-medium text-ink" x-text="sel1.recommendation"></span> ({{ __('AI Assistant') }}).</p></div>

                {{-- Status timeline --}}
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Status timeline') }}</h3>
                    <ol class="space-y-3 border-l border-line pl-4">
                        <template x-for="(h, i) in sel1.history" :key="i">
                            <li class="relative"><span class="absolute -left-[1.4rem] top-1.5 h-2.5 w-2.5 rounded-full bg-action" aria-hidden="true"></span>
                                <p class="text-sm text-ink"><span class="badge" :class="statusTone(h.status)" x-text="h.status === 'detected' ? @js(__('Detected')) : label('statuses', h.status)"></span> <span class="text-muted" x-text="h.by + ' · ' + fmt(h.at)"></span></p>
                                <p class="mt-0.5 text-xs text-muted" x-show="h.note" x-text="h.note"></p></li>
                        </template>
                    </ol>
                    <p class="mt-2 text-xs text-muted" x-show="sel1.high_risk_confirmed_at">{{ __('High-risk confirmation recorded') }}: <span x-text="fmt(sel1.high_risk_confirmed_at)"></span></p></div>

                {{-- Module 11: live-page checks of the change --}}
                <div x-show="sel1.checks && sel1.checks.length"><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Live page checks') }}</h3>
                    <ul class="space-y-1.5"><template x-for="(c, i) in sel1.checks" :key="i">
                        <li class="rounded-lg border border-line px-3 py-2 text-sm"><span class="badge" :class="{ verified: 'badge-success', mismatch: 'badge-danger', unreachable: 'badge-warning', pending: 'badge-info' }[c.status] || 'badge-neutral'" x-text="{ verified: @js(__('Verified')), mismatch: @js(__('Not visible')), unreachable: @js(__('Not reachable')), pending: @js(__('Planned')), cancelled: @js(__('Not needed')) }[c.status] || c.status"></span>
                            <span class="text-muted" x-text="(c.planned ? @js(__('planned for')) + ' ' : '') + fmt(c.at) + ' · ' + ({ recheck: @js(__('automatic re-check')), regression: @js(__('daily check')), manual: @js(__('requested by a person')) }[c.kind] || c.kind)"></span>
                            <p class="mt-0.5 break-words text-xs text-muted" x-show="c.note" x-text="c.note"></p></li></template></ul></div>

                {{-- Module 11: before/after figures of the page (correlation, not proof) --}}
                <template x-if="impact.id === sel1.id && (impact.loading || impact.result)">
                    <div class="rounded-xl border border-line p-3 text-sm" role="status" aria-live="polite">
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Search figures of this page, before and after the change') }}</p>
                        <p class="mt-1 text-muted" x-show="impact.loading">{{ __('Loading…') }}</p>
                        <template x-if="impact.result && !impact.result.ok"><p class="mt-1 text-muted" x-text="impact.result.message"></p></template>
                        <template x-if="impact.result && impact.result.ok">
                            <div class="mt-2 space-y-2">
                                <div class="table-scroll"><table class="w-full text-sm"><thead class="table-head"><tr><th scope="col" class="px-2 py-1.5 text-left"></th><th scope="col" class="px-2 py-1.5 text-right">{{ __('Clicks') }}</th><th scope="col" class="px-2 py-1.5 text-right">{{ __('Impressions') }}</th><th scope="col" class="px-2 py-1.5 text-right">{{ __('CTR %') }}</th><th scope="col" class="px-2 py-1.5 text-right">{{ __('Position') }}</th></tr></thead>
                                    <tbody>
                                        <tr class="table-row"><th scope="row" class="px-2 py-1.5 text-left font-medium text-ink">{{ __('28 days before') }}</th><template x-for="k in ['clicks', 'impressions', 'ctr', 'position']" :key="k"><td class="px-2 py-1.5 text-right tabular-nums text-ink" x-text="impact.result.before ? impact.result.before[k] : '—'"></td></template></tr>
                                        <tr class="table-row"><th scope="row" class="px-2 py-1.5 text-left font-medium text-ink" x-text="@js(__('After')) + ' (' + impact.result.after_days + ' ' + @js(__('days')) + ')'"></th><template x-for="k in ['clicks', 'impressions', 'ctr', 'position']" :key="k"><td class="px-2 py-1.5 text-right tabular-nums text-ink" x-text="impact.result.after ? impact.result.after[k] : '—'"></td></template></tr>
                                    </tbody></table></div>
                                <p class="text-xs text-muted" x-text="impact.result.note"></p>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Comments --}}
                <div><h3 class="mb-2 text-sm font-semibold text-ink">{{ __('Comments') }} (<span x-text="sel1.comments.length"></span>)</h3>
                    <ul class="space-y-2"><template x-for="(c, i) in sel1.comments" :key="i"><li class="rounded-xl border border-line px-3 py-2 text-sm"><p class="text-xs text-muted" x-text="c.by + ' · ' + fmt(c.at)"></p><p class="mt-0.5 whitespace-pre-wrap break-words text-ink" x-text="c.text"></p></li></template>
                        <li class="text-sm text-muted" x-show="sel1.comments.length === 0">{{ __('No comments yet.') }}</li></ul>
                    <form class="mt-3 space-y-2" @submit.prevent="addComment(sel1)" x-show="can(sel1, 'comment')">
                        <label for="ad-comment" class="sr-only">{{ __('Add a comment') }}</label>
                        <textarea id="ad-comment" rows="2" class="input" x-model="commentText" maxlength="1000" placeholder="{{ __('Add a comment') }}" @input="commentError = ''"></textarea>
                        <p class="text-sm text-danger" x-show="commentError" x-text="commentError" role="alert"></p>
                        <button type="submit" class="btn-secondary">{{ __('Post comment') }}</button>
                    </form>
                    <p class="mt-2 text-xs text-muted" x-show="!can(sel1, 'comment')">{{ __('Viewers cannot comment.') }}</p></div>

                {{-- Buttons: only what this role may do in this status. The server will enforce the same rules. --}}
                <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-4">
                    <button type="button" class="btn-secondary" @click="copyAction(sel1)">{{ __('Copy as text') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'assign')" @click="openModal('assign', sel1)">{{ __('Assign') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'edit')" @click="openModal('edit', sel1)">{{ __('Edit') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'submit')" @click="submitApproval(sel1)">{{ __('Send for approval') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'complete')" @click="openModal('complete', sel1)">{{ __('Mark as completed') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'schedule')" @click="openModal('schedule', sel1)">{{ __('Schedule') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'unschedule')" @click="unschedule(sel1)">{{ __('Remove schedule') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'reopen')" @click="reopen(sel1)">{{ __('Reopen') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'retry')" @click="openModal('retry', sel1)">{{ __('Retry') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'recheck')" :disabled="busy" @click="recheck(sel1)">{{ __('Re-check now') }}</button>
                    <button type="button" class="btn-secondary" x-show="sel1.status === 'completed' && !sel1.manual" :disabled="impact.loading" @click="loadImpact(sel1)">{{ __('Show before / after') }}</button>
                    <button type="button" class="btn-secondary" x-show="can(sel1, 'reject')" @click="openModal('reject', sel1)">{{ __('Reject') }}</button>
                    <button type="button" class="btn-primary" x-show="can(sel1, 'approve')" @click="openModal('approve', sel1)"><x-icon name="check-circle" class="h-5 w-5" />{{ __('Approve') }}</button>
                    <button type="button" class="btn-secondary" @click="detailId = null">{{ __('Close') }}</button>
                </div>
                <p class="text-right text-xs text-muted" x-show="!anyAction(sel1)" x-text="canEdit ? @js(__('No changes are possible in this status.')) : @js(__('Read-only: viewers cannot change actions.'))"></p>
            </div>
        </template>
    </aside>
</div>

{{-- Decision dialogs --}}
<div x-show="modal.kind" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="md-title">
    <div class="absolute inset-0 bg-scrim" @click="modal = { kind: '', id: null, ids: [], text: '', phrase: '', when: '', who: '', errors: {} }"></div>
    <form class="card relative max-h-[90vh] w-full max-w-lg space-y-4 overflow-y-auto p-6" @submit.prevent="confirmModal()" novalidate>
        <h2 id="md-title" class="text-base font-semibold text-ink" x-text="{ approve: @js(__('Approve this action')), bulk: @js(__('Approve selected low-risk actions')), reject: @js(__('Reject this action')), edit: @js(__('Edit the proposed value')), schedule: @js(__('Schedule this action')), assign: @js(__('Assign this action')), complete: @js(__('Mark as completed')), retry: @js(__('Retry this action')) }[modal.kind] || ''"></h2>
        <p class="break-words text-sm text-muted" x-show="mAction && modal.kind !== 'bulk'" x-text="mAction && mAction.title"></p>

        <template x-if="modal.kind === 'approve' && mAction">
            <div class="space-y-3">
                <template x-if="mAction.risk === 'high'"><div class="space-y-3">
                    <x-crawls.panel tone="danger" icon="exclamation" :title="__('High-risk change: please read before you confirm')" :subtitle="__('This can change which pages search engines show. A wrong redirect or noindex can remove pages from search results.')" />
                    <div class="rounded-xl border border-line p-3 text-sm"><p class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Exactly what will change') }}</p>
                        <p class="mt-1 break-all text-ink"><span class="font-medium" x-text="mAction.page"></span> · <span x-text="mAction.element"></span></p>
                        <p class="mt-2 break-words font-mono text-xs text-danger line-through" x-text="mAction.current || @js(__('(empty)'))"></p>
                        <p class="mt-1 break-words font-mono text-xs text-success" x-text="mAction.proposed"></p></div>
                    <div><label for="md-phrase" class="mb-1 block text-sm font-medium text-ink">{{ __('Type CONFIRM to approve') }}</label>
                        <input id="md-phrase" data-modal-focus class="input" x-model="modal.phrase" autocomplete="off" autocapitalize="characters" :aria-invalid="!!modal.errors.phrase"></div>
                </div></template>
                <template x-if="mAction.risk !== 'high'"><div class="space-y-2">
                    <p class="text-sm text-ink" x-text="data.meta.integration ? @js(__('Approving records your decision. The change is queued and applied to your website, then the live page is checked.')) : @js(__('Approving records your decision. The change is not applied to your website until an integration is connected.'))"></p>
                    <div class="rounded-xl border border-line p-3 text-sm"><p class="break-words font-mono text-xs text-danger line-through" x-text="mAction.current || @js(__('(empty)'))"></p><p class="mt-1 break-words font-mono text-xs text-success" x-text="mAction.proposed"></p></div>
                    <p class="text-xs text-muted" x-show="mAction.ai && !mAction.edited">{{ __('AI suggestion — review it before you approve.') }}</p>
                </div></template>
                <div><label for="md-comment" class="mb-1 block text-sm font-medium text-ink">{{ __('Comment (optional)') }}</label>
                    <input id="md-comment" class="input" x-model="modal.text" maxlength="500" autocomplete="off"></div>
                <p class="text-sm text-danger" x-show="modal.errors.phrase" x-text="modal.errors.phrase" role="alert"></p>
            </div>
        </template>

        <template x-if="modal.kind === 'bulk'">
            <div class="space-y-3">
                <p class="text-sm text-ink"><span class="font-semibold" x-text="bulkItems.length"></span> {{ __('low-risk actions will be approved:') }}</p>
                <ul class="max-h-48 space-y-1 overflow-y-auto text-sm"><template x-for="a in bulkItems" :key="a.id"><li class="rounded-lg border border-line px-3 py-1.5 text-ink" x-text="a.title"></li></template></ul>
                <p class="text-xs text-muted">{{ __('High-risk actions are never included in a bulk approval.') }}</p>
                <p class="text-sm text-danger" x-show="modal.errors.phrase" x-text="modal.errors.phrase" role="alert"></p>
            </div>
        </template>

        <template x-if="modal.kind === 'reject'"><div><label for="md-text" class="mb-1 block text-sm font-medium text-ink">{{ __('Reason (required)') }}</label>
            <textarea id="md-text" data-modal-focus rows="3" class="input" x-model="modal.text" maxlength="500" :aria-invalid="!!modal.errors.text"></textarea>
            <p class="mt-1 text-sm text-danger" x-show="modal.errors.text" x-text="modal.errors.text" role="alert"></p></div></template>

        <template x-if="modal.kind === 'edit' && mAction"><div>
            <p class="mb-2 rounded-xl border border-warning px-3 py-2 text-xs text-ink" x-show="mAction.status === 'approved' || mAction.status === 'scheduled'">{{ __('This action is already approved. Editing it cancels the approval and sends it back for a new decision.') }}</p>
            <label for="md-text" class="mb-1 block text-sm font-medium text-ink">{{ __('Proposed value') }}</label>
            <textarea id="md-text" data-modal-focus rows="5" class="input font-mono" x-model="modal.text" maxlength="2000" :aria-invalid="!!modal.errors.text"></textarea>
            <p class="mt-1 text-xs text-muted" x-text="modal.text.length + ' / 2000'"></p>
            <p class="mt-1 text-sm text-danger" x-show="modal.errors.text" x-text="modal.errors.text" role="alert"></p></div></template>

        <template x-if="modal.kind === 'schedule'"><div>
            <label for="md-when" class="mb-1 block text-sm font-medium text-ink">{{ __('Run on (your local time)') }}</label>
            <input id="md-when" data-modal-focus type="datetime-local" class="input" x-model="modal.when" :min="minWhen" :max="maxWhen" :aria-invalid="!!modal.errors.when">
            <p class="mt-1 text-xs text-muted">{{ __('Up to 90 days ahead. The time is stored in UTC.') }}<span x-show="!data.meta.integration"> {{ __('It will not run until a website integration is connected.') }}</span></p>
            <p class="mt-1 text-sm text-danger" x-show="modal.errors.when" x-text="modal.errors.when" role="alert"></p></div></template>

        <template x-if="modal.kind === 'assign'"><div>
            <label for="md-who" class="mb-1 block text-sm font-medium text-ink">{{ __('Assign to a project member') }}</label>
            <select id="md-who" data-modal-focus class="input" x-model="modal.who"><option value="">{{ __('Unassigned') }}</option><template x-for="m in data.members" :key="m.id"><option :value="String(m.id)" x-text="m.name"></option></template></select></div></template>

        <template x-if="modal.kind === 'complete'"><div>
            <p class="mb-2 text-sm text-ink">{{ __('This task cannot be applied automatically. Confirm that it was done by hand.') }}</p>
            <label for="md-text" class="mb-1 block text-sm font-medium text-ink">{{ __('Note (required)') }}</label>
            <textarea id="md-text" data-modal-focus rows="3" class="input" x-model="modal.text" maxlength="500" :aria-invalid="!!modal.errors.text"></textarea>
            <p class="mt-1 text-sm text-danger" x-show="modal.errors.text" x-text="modal.errors.text" role="alert"></p></div></template>

        <template x-if="modal.kind === 'retry' && mAction"><p class="text-sm text-ink">{{ __('The action goes back to Approved and is tried again as soon as it can run.') }} <span class="text-muted" x-text="@js(__('Attempts used')) + ': ' + mAction.attempts + ' / ' + mAction.max_attempts"></span></p></template>

        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="btn-secondary" @click="modal = { kind: '', id: null, ids: [], text: '', phrase: '', when: '', who: '', errors: {} }">{{ __('Cancel') }}</button>
            <button type="submit" class="btn-primary" :disabled="busy" x-text="{ approve: @js(__('Approve')), bulk: @js(__('Approve selected')), reject: @js(__('Reject')), edit: @js(__('Save')), schedule: @js(__('Schedule')), assign: @js(__('Assign')), complete: @js(__('Mark as completed')), retry: @js(__('Retry')) }[modal.kind] || ''"></button>
        </div>
    </form>
</div>

{{-- Saving indicator: shown while a request to the server is running (all buttons that send are disabled meanwhile). --}}
<div x-show="busy || loading" x-cloak x-transition.opacity class="fixed right-4 top-4 z-[75] flex items-center gap-2 rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-card" role="status" aria-live="polite">
    <svg class="h-4 w-4 animate-spin text-action" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg><span x-text="busy ? @js(__('Saving…')) : @js(__('Loading…'))"></span>
</div>
