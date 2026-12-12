<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('On-Page SEO')" :subtitle="$project->domain" icon="document">
            @if ($crawl && $analysed)
                <x-audit.export-menu :csv="route('onpage.export', [$project, 'crawl' => $crawl->id] + array_filter($filters) + ['sort' => $sort, 'dir' => $direction])" :pdf="route('onpage.export.pdf', [$project, 'crawl' => $crawl->id] + array_filter($filters) + ['sort' => $sort, 'dir' => $direction])" />
            @endif
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-audit.tabs :project="$project" :crawl="$crawl" />

        @if ($crawl === null)
            <x-crawls.panel tone="neutral" icon="search" :title="__('No analysis yet')" :subtitle="__('The on-page analysis checks the pages of a finished crawl. Run a crawl first.')">
                <a href="{{ route('crawls.index', $project) }}" class="btn-primary inline-flex"><x-icon name="search" class="h-5 w-5" />{{ __('Go to crawls') }}</a>
            </x-crawls.panel>
        @elseif (! $analysed)
            <x-crawls.panel tone="neutral" icon="shield-check" :title="__('This crawl has not been audited yet')" :subtitle="__('Open the audit overview to start the audit. The page scores appear here when it is done.')">
                <a href="{{ route('audit.overview', [$project, 'crawl' => $crawl->id]) }}" class="btn-primary inline-flex"><x-icon name="shield-check" class="h-5 w-5" />{{ __('Open the audit overview') }}</a>
            </x-crawls.panel>
        @else
            @php
                $field = 'mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted';
                $carry = ['crawl' => $crawl->id];
                $sortLink = fn (string $col) => route('onpage.index', [$project] + array_merge(request()->query(), ['sort' => $col, 'dir' => $sort === $col && $direction === 'asc' ? 'desc' : 'asc']));
                $aria = fn (string $col) => $sort === $col ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none';
                $average = $summary['average'] ?? null;
            @endphp

            <form method="GET" action="{{ route('onpage.index', $project) }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="crawl" class="{{ $field }}">{{ __('Crawl') }}</label>
                    <select id="crawl" name="crawl" class="input" onchange="this.form.submit()">
                        @foreach ($crawls as $c)<option value="{{ $c->id }}" @selected($c->id === $crawl->id)>#{{ $c->id }} · {{ ($c->started_at ?? $c->created_at)->format('Y-m-d H:i') }}</option>@endforeach
                    </select>
                </div>
                <noscript><button class="btn-secondary" type="submit">{{ __('Show') }}</button></noscript>
            </form>

            @if ($summary === null)
                <x-crawls.panel tone="warning" icon="exclamation" :title="__('No page scores for this crawl')" :subtitle="__('This crawl was audited before the on-page analysis existed. Run the audit again to score its pages.')">
                    @can('manage', $project)
                        <form method="POST" action="{{ route('audit.analyze', [$project, $crawl]) }}">@csrf<button class="btn-primary" type="submit"><x-icon name="reset" class="h-4 w-4" />{{ __('Run audit again') }}</button></form>
                    @endcan
                </x-crawls.panel>
            @else
                <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-info-card :label="__('On-Page Score')" icon="document" :tone="$score?->on_page === null ? 'neutral' : \App\Models\CrawlScore::tone($score->on_page)" :hint="__('Titles, descriptions, headings, images and links')">{{ $score?->on_page ?? __('n/a') }}@if ($score?->on_page !== null)<span class="text-sm font-medium text-muted"> / 100</span>@endif</x-info-card>
                    <x-info-card :label="__('Content Score')" icon="pencil" :tone="$score?->content === null ? 'neutral' : \App\Models\CrawlScore::tone($score->content)" :hint="__('Thin, duplicate and hard to read text')">{{ $score?->content ?? __('n/a') }}@if ($score?->content !== null)<span class="text-sm font-medium text-muted"> / 100</span>@endif</x-info-card>
                    <x-info-card :label="__('Average Page Score')" icon="chart" :tone="$average === null ? 'neutral' : \App\Models\CrawlScore::tone($average)" :hint="__(':n pages scored', ['n' => $summary['analysed']])">{{ $average ?? __('n/a') }}</x-info-card>
                    <x-info-card :label="__('Median Words')" icon="table" tone="info" :hint="__('Typical page length on this site')">{{ number_format($summary['median_words']) }}</x-info-card>
                </dl>

                <div class="grid gap-6 lg:grid-cols-2">
                    <x-crawls.panel tone="info" icon="chart" :title="__('Page Score Distribution')" :subtitle="__('How many pages fall into each score range.')">
                        @php
                            $max = max(1, max($summary['histogram']));
                        @endphp
                        <div class="flex h-32 items-end gap-1.5" role="img" aria-label="{{ __('Number of pages per score range') }}">
                            @foreach ($summary['histogram'] as $i => $n)
                                <div class="flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $i * 10 }}-{{ $i === 9 ? 100 : $i * 10 + 9 }}: {{ $n }}">
                                    <span class="mb-1 text-center text-xs tabular-nums text-muted">{{ $n }}</span>
                                    <div class="w-full rounded-t {{ $i * 10 < config('seo.onpage.score_bands.poor') ? 'bg-danger' : ($i * 10 < config('seo.onpage.score_bands.fair') ? 'bg-warning' : 'bg-success') }}" style="height: {{ max(2, round(100 * $n / $max)) }}%"></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-1 flex gap-1.5 text-center text-[10px] text-muted">@foreach ($summary['histogram'] as $i => $n)<span class="flex-1">{{ $i * 10 }}</span>@endforeach</div>
                    </x-crawls.panel>
                    <x-crawls.panel tone="neutral" icon="check-circle" :title="__('Score Ranges')" :subtitle="__('Pages by quality. Select one to filter the table.')">
                        <ul class="space-y-2">
                            @foreach ([['poor', __('Poor'), 'danger', __('below :n', ['n' => config('seo.onpage.score_bands.poor')])], ['fair', __('Fair'), 'warning', __(':a to :b', ['a' => config('seo.onpage.score_bands.poor'), 'b' => config('seo.onpage.score_bands.fair') - 1])], ['good', __('Good'), 'success', __(':n or more', ['n' => config('seo.onpage.score_bands.fair')])]] as [$key, $label, $tone, $range])
                                <li class="flex items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-2.5">
                                    <a class="link" href="{{ route('onpage.index', [$project, 'crawl' => $crawl->id, 'score' => $key]) }}">{{ $label }}</a>
                                    <span class="flex items-center gap-2 text-muted">{{ $range }} <x-badge :color="$tone">{{ $summary['bands'][$key] }}</x-badge></span>
                                </li>
                            @endforeach
                        </ul>
                    </x-crawls.panel>
                </div>
            @endif

            <div class="card overflow-hidden" data-keep-scroll>
                <form method="GET" action="{{ route('onpage.index', $project) }}" role="search" class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                    <input type="hidden" name="crawl" value="{{ $crawl->id }}">
                    <div class="min-w-0"><label for="q" class="{{ $field }}">{{ __('Search') }}</label><x-text-input id="q" name="q" icon="search" :value="$filters['q']" :placeholder="__('URL or title')" class="w-full" onchange="this.form.requestSubmit()" /></div>
                    <div class="min-w-0"><label for="issue" class="{{ $field }}">{{ __('Problem') }}</label>
                        <select id="issue" name="issue" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Pages') }}</option>
                            @foreach ($issueFilters as $key => [$label])<option value="{{ $key }}" @selected($filters['issue'] === $key)>{{ __($label) }}</option>@endforeach</select></div>
                    <div class="min-w-0"><label for="score" class="{{ $field }}">{{ __('Score') }}</label>
                        <select id="score" name="score" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Scores') }}</option>
                            @foreach (['poor' => __('Poor'), 'fair' => __('Fair'), 'good' => __('Good')] as $key => $label)<option value="{{ $key }}" @selected($filters['score'] === $key)>{{ $label }}</option>@endforeach</select></div>
                    <div class="min-w-0"><label for="keyword" class="{{ $field }}">{{ __('Target Keyword') }}</label>
                        <select id="keyword" name="keyword" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Pages') }}</option><option value="yes" @selected($filters['keyword'] === 'yes')>{{ __('Has a keyword') }}</option><option value="no" @selected($filters['keyword'] === 'no')>{{ __('No keyword') }}</option></select></div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 sm:col-span-2 lg:col-span-4 lg:justify-end">
                        <noscript><button class="btn-primary h-[2.625rem]" type="submit"><x-icon name="search" class="h-5 w-5" />{{ __('Apply Filters') }}</button></noscript>
                        <a href="{{ route('onpage.index', [$project] + $carry) }}" class="inline-flex h-[2.625rem] items-center gap-1.5 whitespace-nowrap text-sm font-medium text-muted transition hover:text-ink focus:outline-none focus-visible:underline"><x-icon name="reset" class="h-4 w-4" />{{ __('Reset Filters') }}</a>
                    </div>
                </form>

                <div class="border-t border-line pb-1">
                    <x-crawls.section-head :title="__('Pages')" :subtitle="__('Crawl #:id. The lowest scores come first. Open a page for its SEO checklist.', ['id' => $crawl->id])" />
                </div>
                <div class="table-scroll mt-4 border-t border-line">
                    <table class="w-full min-w-[64rem] text-sm">
                        <thead class="table-head"><tr>
                            <th scope="col" class="px-5 py-3.5 text-left" aria-sort="{{ $aria('url') }}"><a href="{{ $sortLink('url') }}" class="hover:text-ink">{{ __('Page') }}</a></th>
                            <th scope="col" class="px-5 py-3.5 text-left" aria-sort="{{ $aria('score') }}"><a href="{{ $sortLink('score') }}" class="hover:text-ink">{{ __('Score') }}</a></th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-right" aria-sort="{{ $aria('title_length') }}"><a href="{{ $sortLink('title_length') }}" class="hover:text-ink">{{ __('Title') }}</a></th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-right" aria-sort="{{ $aria('meta_length') }}"><a href="{{ $sortLink('meta_length') }}" class="hover:text-ink">{{ __('Description') }}</a></th>
                            <th scope="col" class="px-5 py-3.5 text-right" aria-sort="{{ $aria('h1_count') }}"><a href="{{ $sortLink('h1_count') }}" class="hover:text-ink">H1</a></th>
                            <th scope="col" class="px-5 py-3.5 text-right" aria-sort="{{ $aria('word_count') }}"><a href="{{ $sortLink('word_count') }}" class="hover:text-ink">{{ __('Words') }}</a></th>
                            <th scope="col" class="px-5 py-3.5 text-right" aria-sort="{{ $aria('issues') }}"><a href="{{ $sortLink('issues') }}" class="hover:text-ink">{{ __('Issues') }}</a></th>
                        </tr></thead>
                        <tbody>
                            @php
                                $limits = \App\Services\Audit\CrawlContext::thresholdsFor($project);
                                [$tMin, $tMax, $mMin, $mMax] = [(int) $limits['title_min'], (int) $limits['title_max'], (int) $limits['meta_min'], (int) $limits['meta_max']];
                            @endphp
                            @forelse ($pages as $p)
                                @php
                                    $tl = mb_strlen(trim((string) $p->title));
                                    $ml = mb_strlen(trim((string) $p->meta_description));
                                    $tTone = $tl === 0 ? 'danger' : ($tl < $tMin || $tl > $tMax ? 'warning' : 'success');
                                    $mTone = $ml === 0 ? 'danger' : ($ml < $mMin || $ml > $mMax ? 'warning' : 'success');
                                @endphp
                                <tr class="table-row align-top transition hover:bg-canvas">
                                    <td class="max-w-md px-5 py-3.5">
                                        <a class="link break-all font-medium" href="{{ route('onpage.show', [$project, $crawl, $p, 'back' => \App\Support\BackLink::current()]) }}">{{ \Illuminate\Support\Str::limit($p->url, 90) }}</a>
                                        <div class="mt-0.5 break-words text-xs text-muted">{{ $p->title !== null && trim($p->title) !== '' ? \Illuminate\Support\Str::limit($p->title, 100) : __('(no title)') }}</div>
                                        @if ($p->target_keyword)<div class="mt-1"><x-badge color="info">{{ \Illuminate\Support\Str::limit($p->target_keyword, 40) }}</x-badge></div>@endif
                                    </td>
                                    <td class="px-5 py-3.5">@if ($p->seo_score === null)<span class="text-muted">—</span>@else<x-badge :color="\App\Models\CrawlScore::tone($p->seo_score)">{{ $p->seo_score }}</x-badge>@endif</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right"><x-badge :color="$tTone">{{ $tl === 0 ? __('Missing') : $tl }}</x-badge></td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right"><x-badge :color="$mTone">{{ $ml === 0 ? __('Missing') : $ml }}</x-badge></td>
                                    <td class="px-5 py-3.5 text-right"><x-badge :color="$p->h1_count === 1 ? 'success' : ($p->h1_count === 0 ? 'danger' : 'warning')">{{ $p->h1_count }}</x-badge></td>
                                    <td class="px-5 py-3.5 text-right tabular-nums text-ink">{{ number_format($p->word_count) }}</td>
                                    <td class="px-5 py-3.5 text-right tabular-nums {{ $p->onpage_issues > 0 ? 'text-ink' : 'text-muted' }}">{{ $p->onpage_issues }}</td>
                                </tr>
                            @empty
                                <tr class="table-row"><td colspan="7" class="px-5 py-10 text-center text-muted">{{ array_filter($filters) !== [] ? __('No pages match these filters.') : __('This crawl has no pages that can be analysed.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($pages->hasPages())<div class="border-t border-line px-5 py-3">{{ $pages->links() }}</div>@endif
            </div>
            <x-crawls.keep-scroll />
        @endif
    </div>
</x-app-layout>
