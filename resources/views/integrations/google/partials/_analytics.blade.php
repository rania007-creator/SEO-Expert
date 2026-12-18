{{-- Analytics (GA4, organic search only). Shown only when Analytics data exists, otherwise an explanation. Figures come from the server. --}}
<div class="space-y-6">
    @include('integrations.google.partials._states', ['what' => __('Analytics')])

    <template x-if="(state === 'revoked' || hasData || connected) && !hasGa && !hasGaData">
        <x-crawls.panel tone="neutral" icon="chart" :title="__('Analytics is not set up')" :subtitle="__('Choose a Google Analytics 4 property on the Connection page to see organic users, engagement and conversions here.')">
            <button type="button" class="btn-secondary" @click="tab = 'connection'">{{ __('Choose a property') }}</button>
        </x-crawls.panel>
    </template>

    <template x-if="hasGa && !hasGaData && hasData">
        <x-crawls.panel tone="info" icon="reset" :title="__('No Analytics data imported yet')" :subtitle="__('The Analytics property is chosen; its first import runs together with the Search Console import.')">
            <button type="button" class="btn-secondary" @click="tab = 'connection'">{{ __('See sync status') }}</button>
        </x-crawls.panel>
    </template>

    <template x-if="hasGaData">
        <div class="space-y-6">
            @include('integrations.google.partials._controls')

            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <template x-for="k in gaKpi" :key="k.label">
                    <div class="accent-card flex min-h-[7rem] items-start justify-between gap-3 p-5 pl-7" :style="'--tone: var(--color-' + k.tone + ')'">
                        <div class="min-w-0 flex-1"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="k.label"></dt>
                            <dd class="mt-2 text-xl font-bold leading-snug text-ink" x-text="k.value"></dd>
                            <p class="mt-1.5 text-xs text-muted"><template x-if="k.delta"><span class="font-semibold" :class="'text-' + (k.delta.tone === 'neutral' ? 'muted' : k.delta.tone)" x-text="k.delta.text"></span></template> <span x-text="k.hint"></span></p></div>
                        <span class="tint-icon flex h-11 w-11 shrink-0 items-center justify-center rounded-xl"><x-icon name="chart" class="h-5 w-5" /></span>
                    </div>
                </template>
            </dl>

            <x-crawls.panel tone="success" icon="chart" :title="__('Organic Sessions Over Time')" :subtitle="__('Daily sessions and engaged sessions from organic search.')">
                <x-google.chart :label="__('Daily organic sessions')" config="gaChart" />
            </x-crawls.panel>

            <div class="grid gap-6 lg:grid-cols-2">
                <x-crawls.panel tone="info" icon="globe" :title="__('Traffic Channels')" :subtitle="__('All sessions by channel, for context.')">
                    <ul class="space-y-3">
                        <template x-for="c in channels" :key="c.label">
                            <li><div class="flex justify-between text-ink"><span x-text="c.label"></span><span class="tabular-nums" x-text="nf(c.sessions)"></span></div>
                                <div class="mt-1 h-2 overflow-hidden rounded-full bg-canvas"><div class="h-full rounded-full" :class="c.label === 'Organic Search' ? 'bg-action' : 'bg-muted'" :style="'width:' + Math.round(c.sessions / channelMax * 100) + '%'"></div></div></li>
                        </template>
                    </ul>
                </x-crawls.panel>
                <x-crawls.panel tone="neutral" icon="mail" :title="__('Conversions')" :subtitle="__('Key events are counted only when Analytics has them configured.')">
                    <p class="text-muted">{{ __('Organic visits produced') }} <strong class="text-ink" x-text="nf(gaConversions)"></strong> {{ __('key events in the selected dates. If your Analytics property has no key events configured, this stays at 0.') }}</p>
                </x-crawls.panel>
            </div>

            <div class="card overflow-hidden">
                <div class="flex flex-wrap gap-2 px-5 pt-5" role="tablist" aria-label="{{ __('Analytics report') }}">
                    <button type="button" role="tab" @click="gaDim = 'landing_pages'" :aria-selected="gaDim === 'landing_pages'" class="rounded-xl border px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :class="gaDim === 'landing_pages' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">{{ __('Landing pages') }}</button>
                    <button type="button" role="tab" @click="gaDim = 'sources'" :aria-selected="gaDim === 'sources'" class="rounded-xl border px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :class="gaDim === 'sources' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">{{ __('Sources') }}</button>
                </div>
                <div class="table-scroll mt-4 border-t border-line">
                    <table class="w-full min-w-[40rem] text-sm">
                        <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5 text-left" x-text="gaDim === 'sources' ? '{{ __('Source / medium') }}' : '{{ __('Landing page') }}'"></th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Sessions') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Users') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Engagement') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Conversions') }}</th></tr></thead>
                        <tbody>
                            <template x-for="r in gaRows" :key="gaDim + r.label">
                                <tr class="table-row"><td class="max-w-md break-all px-5 py-3.5 font-medium text-ink" x-text="r.label"></td><td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="nf(r.sessions)"></td><td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="nf(r.users)"></td>
                                    <td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="pct(r.engagement_rate)"></td><td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="nf(r.conversions)"></td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </template>
</div>
