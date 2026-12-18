{{-- Overview: KPIs, status chart, the approval queue and the integration notice. Real data from the server. --}}
<div class="space-y-6">
    <template x-if="empty">
        <x-crawls.panel tone="info" icon="check-circle" :title="__('No actions yet')" :subtitle="__('When recommendations from the AI Assistant can be applied to your website, they appear here as actions that wait for your approval.')">
            <button type="button" class="btn-secondary mt-3" x-show="canDecide" :disabled="busy" @click="sync()"><x-icon name="reset" class="h-5 w-5" />{{ __('Create actions from recommendations') }}</button>
        </x-crawls.panel>
    </template>

    <x-crawls.panel x-show="!data.meta.integration" tone="warning" icon="link" :title="__('No website integration connected')" :subtitle="__('Approved actions wait: nothing is changed on your website until a WordPress or custom-site integration is connected (Module 10). You can still review, edit, approve and schedule actions.')" />

    <dl class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <template x-for="k in kpis" :key="k.label">
            <div class="accent-card flex min-h-[7rem] items-start justify-between gap-2 p-4 pl-6" :style="'--tone: var(--color-' + k.tone + ')'">
                <div class="min-w-0 flex-1"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="k.label"></dt>
                    <dd class="mt-2 text-2xl font-bold leading-snug text-ink tabular-nums" x-text="k.value"></dd>
                    <p class="mt-1.5 text-xs text-muted" x-text="k.hint"></p></div>
                <span class="tint-icon hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:flex"><x-icon name="chart" class="h-5 w-5" /></span>
            </div>
        </template>
    </dl>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-crawls.panel tone="info" icon="chart" :title="__('Actions by Status')" :subtitle="__('Where every action is in the approval workflow .')">
            <x-google.chart :label="__('Actions by status')" config="statusChart" />
        </x-crawls.panel>
        <x-crawls.panel tone="warning" icon="check-circle" :title="__('Waiting for Your Decision')" :subtitle="__('High-risk changes come first. They need a second confirmation.')">
            <ul class="space-y-2">
                <template x-for="a in awaiting.slice(0, 6)" :key="a.id">
                    <li><button type="button" @click="detailId = a.id" class="flex w-full items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-2.5 text-left transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                        <span class="min-w-0"><span class="block break-words font-medium text-ink" x-text="a.title"></span><span class="block break-all text-xs text-muted" x-text="a.page"></span></span>
                        <span class="flex shrink-0 items-center gap-2"><span class="badge" :class="riskTone(a.risk)" x-text="label('risks', a.risk)"></span></span></button></li>
                </template>
                <li class="py-4 text-center text-muted" x-show="awaiting.length === 0">{{ __('Nothing is waiting for approval.') }}</li>
            </ul>
            <button type="button" class="btn-secondary mt-4" @click="fStatus = 'pending_approval'; tab = 'list'">{{ __('Open the approval queue') }}<x-icon name="arrow-right" class="h-5 w-5" /></button>
        </x-crawls.panel>
    </div>

    <x-crawls.panel tone="neutral" icon="shield-check" :title="__('How an Action Moves')" :subtitle="__('Every change follows the same path. Only the workflow can change a status.')">
        <ol class="flex flex-wrap items-center gap-2 text-sm">
            <template x-for="(l, k) in data.statuses" :key="k">
                <li class="flex items-center gap-2"><button type="button" class="badge" :class="statusTone(k)" @click="fStatus = k; tab = 'list'" x-text="l + ' · ' + countOf(k)"></button><span class="text-muted" aria-hidden="true" x-show="k !== 'rejected'">→</span></li>
            </template>
        </ol>
    </x-crawls.panel>
</div>
