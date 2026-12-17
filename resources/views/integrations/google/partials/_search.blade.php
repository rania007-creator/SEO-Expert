{{-- Search Console performance explorer (M5.8) + crawl join (M5.9). Figures come from the server (see _script). --}}
@php($tabs = ['queries' => __('Queries'), 'pages' => __('Pages'), 'countries' => __('Countries'), 'devices' => __('Devices'), 'appearance' => __('Search appearance')])
<div class="space-y-6">
    @include('integrations.google.partials._states', ['what' => __('Search Console')])

    <template x-if="hasData">
        <div class="space-y-6">
            @include('integrations.google.partials._controls')

            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <template x-for="k in kpi" :key="k.key">
                    <div class="accent-card flex min-h-[7rem] items-start justify-between gap-3 p-5 pl-7" :style="'--tone: var(--color-' + k.tone + ')'">
                        <div class="min-w-0 flex-1"><dt class="text-xs font-semibold uppercase tracking-wider text-muted" x-text="k.label"></dt>
                            <dd class="mt-2 text-xl font-bold leading-snug text-ink"><span x-text="k.value"></span></dd>
                            <p class="mt-1.5 text-xs text-muted"><template x-if="k.delta"><span class="font-semibold" :class="'text-' + (k.delta.tone === 'neutral' ? 'muted' : k.delta.tone)" x-text="k.delta.text"></span></template> <span x-text="k.hint"></span></p></div>
                        <span class="tint-icon flex h-11 w-11 shrink-0 items-center justify-center rounded-xl"><x-icon name="chart" class="h-5 w-5" /></span>
                    </div>
                </template>
            </dl>

            <x-crawls.panel tone="info" icon="chart" :title="__('Performance Over Time')" :subtitle="__('Daily clicks and impressions for the selected dates.')">
                <x-google.chart :label="__('Daily clicks and impressions')" config="chartConfig" />
            </x-crawls.panel>

            <div class="card overflow-hidden">
                <div class="flex flex-wrap gap-2 px-5 pt-5" role="tablist" aria-label="{{ __('Report type') }}">
                    @foreach ($tabs as $key => $label)
                        <button type="button" role="tab" @click="setDim('{{ $key }}')" :aria-selected="dim === '{{ $key }}'" class="rounded-xl border px-3.5 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                                :class="dim === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-end justify-between gap-3 px-5 pt-5">
                    <div class="min-w-0 flex-1 sm:max-w-sm"><label for="gq" class="sr-only">{{ __('Filter') }}</label><x-text-input id="gq" icon="search" x-model="q" @input="filterChanged()" :placeholder="__('Filter rows')" class="w-full" /></div>
                    <a :href="exportUrl" class="btn-secondary"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</a>
                </div>
                <div class="table-scroll mt-4 border-t border-line">
                    <table class="w-full min-w-[46rem] text-sm">
                        <thead class="table-head"><tr>
                            <th scope="col" class="px-5 py-3.5 text-left" :aria-sort="aria('label')"><button type="button" class="hover:text-ink" @click="sortBy('label')" x-text="({queries:'{{ __('Query') }}',pages:'{{ __('Page') }}',countries:'{{ __('Country') }}',devices:'{{ __('Device') }}',appearance:'{{ __('Appearance') }}'})[dim]"></button></th>
                            @foreach ([['clicks', __('Clicks')], ['impressions', __('Impressions')], ['ctr', __('CTR')], ['position', __('Position')]] as [$k, $l])
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-right" :aria-sort="aria('{{ $k }}')"><button type="button" class="hover:text-ink" @click="sortBy('{{ $k }}')">{{ $l }}<span aria-hidden="true" x-text="sort === '{{ $k }}' ? (dir === 'asc' ? ' ▲' : ' ▼') : ''"></span></button></th>
                            @endforeach
                            <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-right">{{ __('Clicks vs previous') }}</th>
                        </tr></thead>
                        <tbody>
                            <template x-for="r in pageRows" :key="dim + r.label">
                                <tr class="table-row align-top transition hover:bg-canvas">
                                    <td class="max-w-md px-5 py-3.5">
                                        <template x-if="dim === 'pages'"><span><span class="break-all font-medium text-ink" x-text="r.label.replace(/^https?:\/\//, '')"></span>
                                            <span class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span x-show="r.crawled">{{ __('Crawled') }} · <a class="text-action hover:underline" :href="r.detail_url">{{ __('Open page detail') }}</a></span>
                                                <span class="badge badge-warning" x-show="r.problem" x-text="r.problem"></span>
                                                <span class="badge badge-warning" x-show="!r.crawled">{{ __('Not in the latest crawl') }}</span></span></span></template>
                                        <template x-if="dim !== 'pages'"><span class="break-words font-medium text-ink" x-text="r.label"></span></template>
                                    </td>
                                    <td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="nf(r.clicks)"></td><td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="nf(r.impressions)"></td>
                                    <td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="pct(r.ctr)"></td><td class="px-5 py-3.5 text-right tabular-nums text-ink" x-text="pos(r.position)"></td>
                                    <td class="px-5 py-3.5 text-right tabular-nums"><template x-if="r.delta !== null && compare && hasPrev"><span class="badge" :class="Math.abs(r.delta) < 0.05 ? 'badge-neutral' : (r.delta > 0 ? 'badge-success' : 'badge-danger')" x-text="(r.delta > 0 ? '+' : '') + r.delta.toFixed(1) + '%'"></span></template><template x-if="!(r.delta !== null && compare && hasPrev)"><span class="text-muted">—</span></template></td>
                                </tr>
                            </template>
                            <tr class="table-row" x-show="rows.length === 0 && !loading"><td colspan="6" class="px-5 py-10 text-center text-muted">{{ __('No rows match this filter.') }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-sm text-muted">
                    <span><span x-text="nf(total)"></span> {{ __('rows') }} · {{ __('page') }} <span x-text="page"></span> / <span x-text="pageCount"></span></span>
                    <span class="flex gap-2"><button type="button" class="btn-secondary" :disabled="page <= 1" @click="goPage(page - 1)">{{ __('Previous') }}</button><button type="button" class="btn-secondary" :disabled="page >= pageCount" @click="goPage(page + 1)">{{ __('Next') }}</button></span>
                </div>
            </div>

            {{-- M5.9: pages with impressions but crawl problems --}}
            <x-crawls.panel tone="warning" icon="exclamation" :title="__('Pages With Search Impressions and Crawl Problems')" :subtitle="__('Google shows these pages, but the latest crawl found a problem. Fixing them is the quickest win.')">
                <p class="text-muted" x-show="data.crawl_join.length === 0">{{ __('No problem found: every page with search impressions was crawled without a problem, or no crawl exists yet.') }}</p>
                <ul class="space-y-2">
                    <template x-for="p in data.crawl_join" :key="p.url">
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-surface px-4 py-2.5"><span class="min-w-0 break-all font-medium text-ink" x-text="p.url.replace('https://', '')"></span>
                            <span class="flex items-center gap-2 text-muted"><span class="tabular-nums" x-text="nf(p.impressions) + ' {{ __('impressions') }}'"></span><span class="badge" :class="'badge-' + p.tone" x-text="p.problem"></span></span></li>
                    </template>
                </ul>
            </x-crawls.panel>

        </div>
    </template>
</div>
