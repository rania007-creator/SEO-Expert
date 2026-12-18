{{-- Search-intent labelling with AI (M8.9): rule-based label next to the AI label; the user has the final say. --}}
<div class="card overflow-hidden">
    <div class="space-y-4 p-5">
        <p class="text-sm text-muted">{{ __('Module 6 labels intent with fixed rules. The AI gives a second opinion with a confidence score and a reason. The label you choose is the one used everywhere else.') }}</p>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="sm:w-72"><label for="if" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Show') }}</label>
                <select id="if" class="input" x-model="intentFilter"><option value="all">{{ __('All keywords') }}</option><option value="differs">{{ __('Rule and AI disagree') }}</option><option value="pending">{{ __('Waiting for a decision') }}</option><option value="confirmed">{{ __('Confirmed') }}</option><option value="overridden">{{ __('Changed by you') }}</option></select></div>
            <p class="text-sm text-muted"><span class="font-semibold text-ink tabular-nums" x-text="differCount"></span> {{ __('keywords where the two labels differ') }}</p>
        </div>
    </div>
    <div class="table-scroll overflow-y-hidden border-t border-line">
        <table class="w-full min-w-[44rem] text-sm">
            <thead class="table-head"><tr><th scope="col" class="px-4 py-3 text-left">{{ __('Keyword') }}</th><th scope="col" class="px-3 py-3 text-left">{{ __('Rule-based') }}</th><th scope="col" class="px-3 py-3 text-left">{{ __('AI label') }}</th><th scope="col" class="px-3 py-3 text-right">{{ __('Confidence') }}</th><th scope="col" class="px-3 py-3 text-left">{{ __('Final intent') }}</th><th scope="col" class="w-12 px-3 py-3"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
            <tbody>
                <template x-for="i in iRows" :key="i.id">
                    <tr class="table-row align-top">
                        <td class="px-4 py-3"><span class="break-words font-medium text-ink" x-text="i.keyword"></span><span class="mt-1 block text-xs text-muted" x-text="i.reason"></span></td>
                        <td class="px-3 py-3"><span class="badge badge-neutral" x-show="i.rule" x-text="label('intent_labels', i.rule)"></span><span class="text-xs text-muted" x-show="!i.rule">{{ __('Unclear') }}</span></td>
                        <td class="px-3 py-3"><span class="badge" :class="i.rule === i.ai ? 'badge-success' : 'badge-warning'" x-show="i.ai" x-text="label('intent_labels', i.ai)"></span><span class="text-xs text-muted" x-show="!i.ai">{{ __('Not labelled yet') }}</span></td>
                        <td class="px-3 py-3 text-right"><span class="badge" :class="confTone(i.confidence)" x-show="i.ai" x-text="i.confidence + '%'"></span></td>
                        <td class="px-3 py-3">
                            <template x-if="canManage"><span><label class="sr-only" :for="'fi-' + i.id" x-text="@js(__('Final intent for')) + ' ' + i.keyword"></label>
                                <select :id="'fi-' + i.id" class="input !py-1.5" :value="i.final || ''" @change="chooseIntent(i, $event.target.value)"><option value="">{{ __('Not decided') }}</option><template x-for="(l, k) in data.intent_labels" :key="k"><option :value="k" :selected="i.final === k" x-text="l"></option></template></select></span></template>
                            <template x-if="!canManage"><span class="badge" :class="statusTone(i.status)" x-text="i.final ? label('intent_labels', i.final) : @js(__('Not decided'))"></span></template></td>
                        <td class="px-3 py-3 text-right"><button type="button" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :aria-label="@js(__('Actions for')) + ' ' + i.keyword" aria-haspopup="menu" :aria-expanded="menu.open && menu.kind === 'intent' && menu.id === i.id" @click="openMenu($event, 'intent', i.id)"><x-icon name="dots" /></button></td>
                    </tr>
                </template>
                <tr class="table-row" x-show="iRows.length === 0"><td colspan="6" class="px-5 py-10 text-center text-muted"><span x-show="intents.length === 0">{{ __('No keywords labelled yet. Generate recommendations to label your tracked keywords.') }}</span><span x-show="intents.length > 0">{{ __('No keywords match this filter.') }}</span></td></tr>
            </tbody>
        </table>
    </div>
</div>
