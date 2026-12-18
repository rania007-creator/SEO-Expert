<x-app-layout>
    <x-slot name="header">
        @php
            $backUrl = \App\Support\BackLink::resolve(request(), $project, route('crawls.show', [$project, $crawl]));
        @endphp
        <div class="flex items-center gap-4">
            <x-crawls.back-link :href="$backUrl" />
            <div class="min-w-0 flex-1"><x-page-header :title="__('Page Details')" :subtitle="__('Crawl #:id', ['id' => $crawl->id]).' · '.$project->domain" icon="globe" /></div>
        </div>
    </x-slot>

    @php
        $yes = fn ($v) => $v ? __('Yes') : __('No');
        $statusText = $page->blocked_by_robots ? __('Blocked') : ($page->status_code ?? str_replace('_', ' ', (string) $page->fetch_error));
        $statusTone = $page->blocked_by_robots ? 'warning' : ($page->status_code === null ? 'danger' : ($page->status_code >= 400 ? 'danger' : ($page->status_code >= 300 ? 'info' : 'success')));
        $groups = [
            ['title' => __('Indexing'), 'subtitle' => __('Whether search engines can index this page.'), 'icon' => 'shield-check', 'tone' => 'success', 'facts' => [
                __('Indexable') => $yes($page->is_indexable),
                __('Meta robots') => $page->robots_meta ?? '—',
                __('X-Robots-Tag') => $page->x_robots_tag ?? '—',
                __('Canonical') => $page->canonical_url ?? '—',
                __('In sitemap') => $yes($page->in_sitemap),
                __('Orphan page') => $yes($page->is_orphan),
            ]],
            ['title' => __('Content'), 'subtitle' => __('What the page delivers.'), 'icon' => 'document', 'tone' => 'info', 'facts' => [
                __('Content type') => $page->content_type ?? '—',
                __('Language') => $page->lang ?? '—',
                __('Words') => number_format((int) $page->word_count),
                __('Size') => $page->size_bytes !== null ? number_format($page->size_bytes).' bytes' : '—',
                __('Structured data') => $page->schema_types ? implode(', ', $page->schema_types) : '—',
            ]],
            ['title' => __('Technical'), 'subtitle' => __('How the page is built and served.'), 'icon' => 'cog', 'tone' => 'warning', 'facts' => [
                __('Depth') => $page->depth,
                __('Response time') => $page->response_time_ms !== null ? $page->response_time_ms.' ms' : '—',
                __('Viewport tag') => $yes($page->has_viewport),
                __('Open Graph tags') => $yes($page->has_open_graph),
                __('Scripts / stylesheets / images') => $page->scripts_count.' / '.$page->stylesheets_count.' / '.$page->images_count,
                __('Insecure (mixed content) resources') => $page->mixed_content_count,
                __('Meta refresh target') => $page->meta_refresh_url ?? '—',
            ]],
        ];
    @endphp

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-crawls.panel tone="info" icon="link" :title="__('Page')" :subtitle="__('The address that was crawled and what it says about itself.')">
            <dl class="space-y-4">
                <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('URL') }}</dt><dd class="mt-1 break-all font-medium text-ink">{{ $page->url }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Title') }}</dt><dd class="mt-1 break-words text-base font-semibold text-ink">{{ $page->title ?? '—' }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Meta description') }}</dt><dd class="mt-1 break-words text-ink">{{ $page->meta_description ?? '—' }}</dd></div>
            </dl>
        </x-crawls.panel>

        <dl class="grid gap-4 sm:grid-cols-2 {{ $page->seo_score !== null ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }}">
            <x-info-card :label="__('Status')" icon="check-circle" :tone="$statusTone" :hint="$page->blocked_by_robots ? __('Not requested (blocked by robots.txt)') : __('HTTP response of this page')"><x-badge :color="$statusTone">{{ $statusText }}</x-badge></x-info-card>
            <x-info-card :label="__('Response Time')" icon="chart" tone="warning" :hint="__('Time the server took to answer')">{{ $page->response_time_ms !== null ? $page->response_time_ms.' ms' : '—' }}</x-info-card>
            <x-info-card :label="__('Words')" icon="document" tone="info" :hint="__('Visible words on the page')">{{ number_format((int) $page->word_count) }}</x-info-card>
            <x-info-card :label="__('Inbound Links')" icon="link" tone="success" :hint="__('Pages that link here')">{{ $inbound->total() }}</x-info-card>
            @if ($page->seo_score !== null)
                <a href="{{ route('onpage.show', [$project, $crawl, $page, 'back' => \App\Support\BackLink::current()]) }}" class="block rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                    <x-info-card :label="__('SEO Score')" icon="document" :tone="\App\Models\CrawlScore::tone($page->seo_score)" :hint="__('Open the SEO checklist')">{{ $page->seo_score }}<span class="text-sm font-medium text-muted"> / 100</span></x-info-card>
                </a>
            @endif
        </dl>

        <div class="grid gap-6 lg:grid-cols-3">
            @foreach ($groups as $g)
                <x-crawls.panel :tone="$g['tone']" :icon="$g['icon']" :title="$g['title']" :subtitle="$g['subtitle']">
                    <dl class="divide-y divide-line">
                        @foreach ($g['facts'] as $label => $value)
                            <div class="grid grid-cols-5 gap-3 py-2.5 first:pt-0 last:pb-0">
                                <dt class="col-span-2 text-muted">{{ $label }}</dt>
                                <dd class="col-span-3 break-all text-ink">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-crawls.panel>
            @endforeach
        </div>

        <div class="card overflow-hidden">
            <x-crawls.section-head :title="__('Issues').' ('.$issues->count().')'" :subtitle="__('Problems the audit found on this page (technical, on-page and content).')" />
            <ul class="mt-4 divide-y divide-line border-t border-line text-sm">
                @forelse ($issues as $issue)
                    <li class="space-y-2 px-5 py-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-badge :color="$issue->severity->color()">{{ $issue->severity->label() }}</x-badge>
                            <x-badge :color="$issue->status->color()">{{ $issue->status->label() }}</x-badge>
                            <a class="link font-medium" href="{{ route('audit.rule', [$project, $issue->rule_code, 'crawl' => $crawl->id, 'back' => \App\Support\BackLink::current()]) }}">{{ $registry->has($issue->rule_code) ? $registry->get($issue->rule_code)->title() : $issue->rule_code }}</a>
                        </div>
                        @include('audit._evidence', ['issue' => $issue])
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-muted">{{ $crawl->analysis_status === \App\Enums\AnalysisStatus::Completed ? __('No issues were found on this page.') : __('This crawl has not been audited yet.') }}</li>
                @endforelse
            </ul>
        </div>

        @if ($page->page_metrics)
            @php($m = (array) $page->page_metrics)
            <x-crawls.panel tone="info" icon="chart" :title="__('Core Web Vitals')" :subtitle="__('Speed signals from Google PageSpeed Insights (:s).', ['s' => $m['strategy'] ?? 'mobile'])">
                <dl class="grid gap-4 sm:grid-cols-5">
                    @foreach ([__('Score') => $m['performance_score'] ?? null, 'LCP' => isset($m['lcp_ms']) ? number_format($m['lcp_ms'] / 1000, 1).' s' : null, 'CLS' => $m['cls'] ?? null, 'FCP' => isset($m['fcp_ms']) ? number_format($m['fcp_ms'] / 1000, 1).' s' : null, 'TBT' => isset($m['tbt_ms']) ? $m['tbt_ms'].' ms' : null] as $label => $value)
                        <div><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ $label }}</dt><dd class="mt-1 text-lg font-bold text-ink">{{ $value ?? '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-crawls.panel>
        @endif

        @if ($page->redirect_path)
            <x-crawls.panel tone="info" icon="arrow-right" :title="__('Redirect path')" :subtitle="__('The hops followed before the final address was reached.')">
                <ol class="list-decimal space-y-2 ps-5 text-ink">
                    @foreach ($page->redirect_path as $hop)<li><x-badge color="info">{{ $hop['status'] }}</x-badge> <span class="break-all">{{ $hop['url'] }}</span></li>@endforeach
                    <li><span class="text-muted">{{ __('Ends at') }}</span> <span class="break-all">{{ $page->final_url }}</span></li>
                </ol>
            </x-crawls.panel>
        @endif

        @if ($page->headings)
            <x-crawls.panel tone="info" icon="menu" :title="__('Headings outline')" :subtitle="__('The structure of headings on the page.')">
                <ul class="space-y-1.5">
                    @foreach ($page->headings as $h)
                        <li style="padding-left: {{ ($h['level'] - 1) * 1.25 }}rem" class="text-ink"><span class="me-2 rounded bg-canvas px-1.5 py-0.5 text-xs font-semibold text-muted">H{{ $h['level'] }}</span>{{ $h['text'] !== '' ? $h['text'] : __('(empty heading)') }}</li>
                    @endforeach
                </ul>
            </x-crawls.panel>
        @endif

        @if ($searchMetrics)
            <x-google.page-metrics :page="$searchMetrics" />
        @endif

        @if ($pageKeywords->isNotEmpty() || $pageOpportunities->isNotEmpty())
            <x-crawls.panel tone="info" icon="search" :title="__('Keywords and opportunities')" :subtitle="__('Queries that rank with this page (last 28 days) and the opportunities found for it.')">
                <div class="grid gap-6 lg:grid-cols-2">
                    <ul class="space-y-2 text-sm">
                        @forelse ($pageKeywords as $k)
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-surface px-4 py-2.5"><span class="break-words font-medium text-ink">{{ $k->keyword }}</span>
                                <span class="tabular-nums text-muted">{{ __('pos') }} {{ $k->current_position === null ? '—' : number_format($k->current_position, 1) }} · {{ number_format($k->current_clicks) }} {{ __('clicks') }}</span></li>
                        @empty
                            <li class="text-muted">{{ __('No keyword ranks with this page yet.') }}</li>
                        @endforelse
                    </ul>
                    <ul class="space-y-2 text-sm">
                        @forelse ($pageOpportunities as $o)
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-surface px-4 py-2.5"><span class="break-words text-ink">{{ $o->query }} <span class="badge badge-neutral">{{ ucfirst(str_replace('_', ' ', $o->type)) }}</span></span>
                                <span class="tabular-nums text-muted">{{ __('score') }} {{ $o->score }} · +{{ number_format($o->gain) }} {{ __('clicks') }}</span></li>
                        @empty
                            <li class="text-muted">{{ __('No opportunities for this page.') }}</li>
                        @endforelse
                    </ul>
                </div>
                <a href="{{ route('keywords.index', $project) }}" class="link mt-4 inline-block text-sm">{{ __('Open all keywords') }}</a>
            </x-crawls.panel>
        @endif

        <div class="grid gap-6 lg:grid-cols-2" data-keep-scroll>
            <div class="card overflow-hidden">
                <x-crawls.tone-head tone="success" icon="arrow-left" :title="__('Pages linking here').' ('.$inbound->total().')'" :subtitle="__('Internal pages that point to this page.')" />
                <ul class="divide-y divide-line text-sm">
                    @forelse ($inbound as $l)
                        <li class="px-5 py-3"><a class="link break-all" href="{{ route('crawls.pages.show', [$project, $crawl, $l->page_id, 'back' => \App\Support\BackLink::current()]) }}">{{ $l->url }}</a>
                            <div class="mt-0.5 text-xs text-muted">{{ __('Anchor') }}: {{ $l->anchor_text ?? '—' }}@if ($l->is_nofollow) · nofollow @endif</div></li>
                    @empty
                        <li class="px-5 py-6 text-center text-muted">{{ __('No internal links point to this page.') }}</li>
                    @endforelse
                </ul>
                @if ($inbound->hasPages())<div class="border-t border-line px-5 py-3">{{ $inbound->links() }}</div>@endif
            </div>
            <div class="card overflow-hidden">
                <x-crawls.tone-head tone="warning" icon="link" :title="__('Links on this page').' ('.$outbound->total().')'" :subtitle="__('Every link found on the page.')" />
                <ul class="divide-y divide-line text-sm">
                    @forelse ($outbound as $l)
                        <li class="px-5 py-3"><span class="break-all text-ink">{{ $l->to_url }}</span>
                            <div class="mt-0.5 text-xs text-muted">{{ $l->is_internal ? __('Internal') : __('External') }}
                                @if ($l->toPage) · {{ $l->toPage->blocked_by_robots ? __('blocked') : $l->toPage->status_code }} @endif
                                · {{ __('Anchor') }}: {{ $l->anchor_text ?? '—' }}@if ($l->is_nofollow) · nofollow @endif</div></li>
                    @empty
                        <li class="px-5 py-6 text-center text-muted">{{ __('This page has no links.') }}</li>
                    @endforelse
                </ul>
                @if ($outbound->hasPages())<div class="border-t border-line px-5 py-3">{{ $outbound->links() }}</div>@endif
            </div>
        </div>

        <div class="card overflow-hidden">
            <x-crawls.tone-head tone="neutral" icon="document" :title="__('Images').' ('.$imagesTotal.')'" :subtitle="__('Images found on the page and whether they have alt text.')" />
            <div class="table-scroll">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead class="table-head"><tr><th scope="col" class="px-5 py-3.5 text-left">{{ __('Image') }}</th><th scope="col" class="px-5 py-3.5 text-left">{{ __('Alt text') }}</th><th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left">{{ __('Size') }}</th></tr></thead>
                    <tbody>
                        @forelse ($images as $img)
                            <tr class="table-row align-top"><td class="break-all px-5 py-3 text-ink">{{ $img->src }}</td>
                                <td class="px-5 py-3">@if ($img->has_alt)<span class="text-ink">{{ $img->alt }}</span>@else<x-badge color="warning">{{ $img->alt === null ? __('Missing') : __('Empty') }}</x-badge>@endif</td>
                                <td class="whitespace-nowrap px-5 py-3 text-muted">{{ $img->width && $img->height ? $img->width.'×'.$img->height : '—' }}</td></tr>
                        @empty
                            <tr class="table-row"><td colspan="3" class="px-5 py-6 text-center text-muted">{{ __('No images on this page.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <x-crawls.keep-scroll />
    </div>
</x-app-layout>
