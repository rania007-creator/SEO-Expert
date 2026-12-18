{{-- Layout preview (paper pages), share-link dialog, delete confirmation and the "needs the backend" dialog. All browser-only. --}}

{{-- Row action menu (three dots) of the History and Schedules tables. Shows the same actions as before, under the same role and status rules. --}}
<div x-show="menu.open" x-cloak x-ref="menuPanel" @click.outside="menu.open = false" @keydown.escape.stop="menu.open = false" @scroll.capture.window="menu.open = false" @resize.window="menu.open = false"
     role="menu" aria-label="{{ __('Row actions') }}" class="fixed z-[56] w-52 rounded-xl border border-line bg-surface py-1.5 text-sm shadow-card"
     :style="'margin:0; left:' + menu.x + 'px; top:' + menu.y + 'px;' + (menu.up ? 'transform: translateY(-100%);' : '')">
    @php($item = 'flex w-full items-center gap-3 px-3.5 py-2 text-left text-ink transition hover:bg-canvas focus:bg-canvas focus:outline-none disabled:cursor-not-allowed disabled:opacity-50')
    <template x-if="menuReport"><div>
        <button type="button" role="menuitem" class="{{ $item }}" :disabled="menuReport.status !== 'ready'" @click="act(function (it) { download(it); })"><x-icon name="upload" class="h-4 w-4 rotate-180 text-muted" />{{ __('Download') }}</button>
        <button type="button" role="menuitem" class="{{ $item }}" x-show="canManage && menuReport.status === 'ready'" @click="act(function (it) { openModal('share', it); })"><x-icon name="link" class="h-4 w-4 text-muted" />{{ __('Share') }}</button>
        <button type="button" role="menuitem" class="{{ $item }}" x-show="canManage && (menuReport.status === 'ready' || menuReport.status === 'failed')" @click="act(function (it) { regenerate(it); })"><x-icon name="reset" class="h-4 w-4 text-muted" />{{ __('Regenerate') }}</button>
        <button type="button" role="menuitem" class="{{ $item }}" x-show="canManage && menuReport.status !== 'queued' && menuReport.status !== 'generating'" @click="act(function (it) { openModal('delete', it); })"><x-icon name="x" class="h-4 w-4 text-muted" />{{ __('Delete') }}</button>
    </div></template>
    <template x-if="menuSched"><div>
        <button type="button" role="menuitem" class="{{ $item }}" :disabled="!canManage" @click="act(function (it) { toggleSched(it); })"><x-icon name="bell" class="h-4 w-4 text-muted" /><span x-text="menuSched.active ? @js(__('Pause')) : @js(__('Resume'))"></span></button>
        <button type="button" role="menuitem" class="{{ $item }}" :disabled="!canManage" @click="act(function (it) { removeSched(it); })"><x-icon name="x" class="h-4 w-4 text-muted" />{{ __('Remove') }}</button>
    </div></template>
</div>

{{-- Layout preview: what the PDF will look like (cover, contents, summary, one block per section). Fixed sentences, sample numbers. The page follows the theme. --}}
<div x-show="previewItem" x-cloak class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="pv-title">
    <div class="absolute inset-0 bg-scrim" @click="previewId = null; previewLive = false"></div>
    <aside class="relative h-full w-full max-w-3xl overflow-y-auto bg-canvas p-4 shadow-card sm:p-6">
        <template x-if="previewItem">
            <div class="space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><h2 id="pv-title" class="break-words text-lg font-semibold text-ink">{{ __('Report layout preview') }}</h2><p class="text-xs text-muted">{{ __('Sample numbers and sample layout. The real PDF is built on the server from your data.') }}</p></div>
                    <button type="button" class="rounded-lg p-1.5 text-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" @click="previewId = null; previewLive = false" aria-label="{{ __('Close') }}"><x-icon name="x" /></button>
                </div>

                {{-- Page 1: cover --}}
                <section class="rounded-xl border border-line bg-surface p-8 text-ink shadow-card" aria-label="{{ __('Page 1: cover') }}">
                    <div class="h-1.5 w-20 rounded-full" :style="'background:' + accentCss"></div>
                    <template x-if="logoUrl"><img :src="logoUrl" alt="" class="mt-5 max-h-14 w-auto object-contain"></template>
                    <p class="mt-14 break-words text-3xl font-bold leading-tight" x-text="previewItem.title"></p>
                    <p class="mt-2 text-muted" x-text="brand.subtitle"></p>
                    <p class="mt-8 text-sm text-muted"><span x-text="data.project.domain"></span> · <span x-text="fmtDay(previewItem.period_start)"></span> – <span x-text="fmtDay(previewItem.period_end)"></span></p>
                    <p class="mt-1 text-sm text-muted" x-show="brand.client" x-text="@js(__('Prepared for')) + ' ' + brand.client"></p>
                    <p class="text-sm text-muted" x-show="brand.prepared_by" x-text="@js(__('Prepared by')) + ' ' + brand.prepared_by"></p>
                    <p class="mt-6 whitespace-pre-wrap break-words rounded-lg bg-canvas p-3 text-sm text-ink" x-show="previewItem.notes" x-text="previewItem.notes"></p>
                    <p class="mt-10 border-t border-line pt-2 text-[11px] text-muted"><span x-show="brand.show_credit">{{ __('Generated by SEO EXPERT') }} · </span>{{ __('Page') }} 1</p>
                </section>

                {{-- Page 2: contents (long reports only) --}}
                <section class="rounded-xl border border-line bg-surface p-8 text-ink shadow-card" x-show="toc.length > 0" aria-label="{{ __('Page 2: contents') }}">
                    <h3 class="text-xl font-bold" :style="'color:' + accentCss">{{ __('Contents') }}</h3>
                    <ol class="mt-4 space-y-2 text-sm"><template x-for="t in toc" :key="t.n"><li class="flex items-baseline gap-2"><span class="text-muted" x-text="t.n + '.'"></span><span class="font-medium" x-text="t.label"></span><span class="flex-1 border-b border-dotted border-line"></span><span class="text-muted" x-text="t.page"></span></li></template></ol>
                    <p class="mt-10 border-t border-line pt-2 text-[11px] text-muted"><span x-show="brand.show_credit">{{ __('Generated by SEO EXPERT') }} · </span>{{ __('Page') }} 2</p>
                </section>

                {{-- Section blocks --}}
                <template x-for="(k, i) in previewItem.sections" :key="k">
                    <section class="rounded-xl border border-line bg-surface p-8 text-ink shadow-card" :aria-label="sectionLabel(k)">
                        <h3 class="text-xl font-bold" :style="'color:' + accentCss" x-text="(i + 1) + '. ' + sectionLabel(k)"></h3>
                        <template x-if="k === 'executive_summary'"><ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm text-ink"><li x-text="sentence('clicks')"></li><li x-text="sentence('health')"></li><li x-text="sentence('issues')"></li><li x-text="sentence('keywords')"></li><li x-text="sentence('actions')"></li></ul></template>
                        <template x-if="k !== 'executive_summary'"><div>
                            <div class="mt-3 grid grid-cols-3 gap-3"><template x-for="f in blockFacts(k)" :key="f[0]"><div class="rounded-lg border border-line p-3"><p class="text-[11px] font-semibold uppercase tracking-wide text-muted" x-text="f[0]"></p><p class="mt-1 text-lg font-bold" x-text="f[1]"></p></div></template></div>
                            <div class="mt-4 flex h-24 items-end gap-1.5" aria-hidden="true"><template x-for="n in 14" :key="n"><div class="flex-1 rounded-t" :style="'background:' + accentCss + ';opacity:.75;height:' + (30 + ((n * 37 + i * 11) % 60)) + '%'"></div></template></div>
                            <p class="mt-1 text-[11px] text-muted">{{ __('Sample chart. The PDF draws real charts as images generated on the server.') }}</p></div></template>
                        <p class="mt-8 border-t border-line pt-2 text-[11px] text-muted"><span x-show="brand.show_credit">{{ __('Generated by SEO EXPERT') }} · </span>{{ __('Page') }} <span x-text="3 + i * 2"></span></p>
                    </section>
                </template>
                <p class="rounded-xl border border-line bg-surface p-4 text-center text-sm text-muted" x-show="previewItem.sections.length === 0">{{ __('No sections selected: the report would only have a cover page.') }}</p>
            </div>
        </template>
    </aside>
</div>

{{-- Share link / delete dialog --}}
<div x-show="modal.kind && mItem" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="md-title">
    <div class="absolute inset-0 bg-scrim" @click="closeModal()"></div>
    <div class="card relative w-full max-w-lg space-y-4 p-6">
        <h2 id="md-title" class="text-base font-semibold text-ink" x-text="modal.kind === 'share' ? @js(__('Share this report')) : @js(__('Delete this report'))"></h2>
        <p class="break-words text-sm text-muted" x-text="mItem && mItem.title"></p>

        <template x-if="modal.kind === 'share' && mItem"><div class="space-y-3">
            <p class="text-sm text-ink">{{ __('Anyone with the link can view the PDF until it expires. They cannot change it or see anything else in the project.') }}</p>
            <template x-if="shareActive(mItem)"><div class="space-y-3 rounded-xl border border-line bg-canvas p-3">
                <label for="sh-url" class="block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Sample link (not a working link)') }}</label>
                <div class="flex gap-2"><input id="sh-url" type="text" readonly class="input font-mono text-xs" :value="shareUrl(mItem)" @focus="$event.target.select()"><button type="button" class="btn-secondary shrink-0" @click="copyShare()">{{ __('Copy') }}</button></div>
                <p class="text-xs text-muted">{{ __('Expires') }} <span x-text="fmtAt(mItem.share.expires)"></span> · <span x-text="mItem.share.views"></span> {{ __('views') }}</p>
                <button type="button" class="btn-secondary" @click="revokeShare()"><x-icon name="minus-circle" class="h-5 w-5" />{{ __('Revoke the link') }}</button></div></template>
            <template x-if="!shareActive(mItem)"><div>
                <p class="mb-2 text-sm text-muted" x-show="mItem.share">{{ __('The previous link was revoked or has expired.') }}</p>
                <label for="sh-days" class="mb-1 block text-sm font-medium text-ink">{{ __('Link expires after (days)') }}</label>
                <input id="sh-days" type="number" min="1" max="90" class="input" x-model.number="modal.days" :aria-invalid="!!modal.errors.days">
                <p class="mt-1 text-xs text-muted">{{ __('Default 14 days, at most 90. Only a hashed token is stored, never the link itself.') }}</p>
                <p class="mt-1 text-sm text-danger" x-show="modal.errors.days" x-text="modal.errors.days" role="alert"></p>
                <button type="button" class="btn-primary mt-3" @click="createShare()"><x-icon name="link" class="h-5 w-5" />{{ __('Create link') }}</button></div></template>
        </div></template>

        <template x-if="modal.kind === 'delete'"><p class="text-sm text-ink">{{ __('The PDF and its share link are removed for good. This cannot be undone.') }}</p></template>

        <div class="flex flex-wrap justify-end gap-2"><button type="button" class="btn-secondary" @click="closeModal()" x-text="modal.kind === 'share' ? @js(__('Close')) : @js(__('Cancel'))"></button>
            <button type="button" class="btn-primary" x-show="modal.kind === 'delete'" @click="confirmDelete()">{{ __('Delete report') }}</button></div>
    </div>
</div>

{{-- Needs the backend --}}
<div x-show="unwired" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="unwired-title">
    <div class="absolute inset-0 bg-scrim" @click="unwired = null"></div>
    <div class="card relative w-full max-w-md space-y-3 p-6">
        <div class="flex items-center gap-2"><x-google.not-wired /><h2 id="unwired-title" class="text-base font-semibold text-ink"><span x-text="unwired?.action"></span>: {{ __('not available yet') }}</h2></div>
        <p class="text-sm text-muted">{{ __('This button needs a backend that has not been built. Nothing was changed.') }}</p>
        <p class="text-sm text-muted" x-show="unwired?.detail" x-text="unwired?.detail"></p>
        <div class="flex justify-end"><button type="button" class="btn-primary" @click="unwired = null">{{ __('Understood') }}</button></div>
    </div>
</div>
