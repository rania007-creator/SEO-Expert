<x-app-layout>
    <x-slot name="header">
        @php
            $backUrl = \App\Support\BackLink::resolve(request(), $project, route('crawls.index', $project));
            $carry = \App\Support\BackLink::carry(request(), $project);
        @endphp
        <div class="flex items-center gap-4">
            <x-crawls.back-link :href="$backUrl" />
            <div class="min-w-0 flex-1">
                <x-page-header :title="__('Crawl #:id', ['id' => $crawl->id])" :subtitle="$project->domain" icon="search">
                    <x-crawls.export-menu :csv="route('crawls.export', [$project, $crawl] + request()->query())" :pdf="route('crawls.export.pdf', [$project, $crawl] + request()->query())" />
                </x-page-header>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @if ($crawl->status->isActive())
            <x-crawls.progress :project="$project" :crawl="$crawl" />
        @endif

        @if ($crawl->status === \App\Enums\CrawlStatus::Failed)
            <x-crawls.panel tone="danger" icon="exclamation" :title="__('This crawl failed')" role="alert"><span class="text-ink">{{ $crawl->error_message ?? __('The crawl failed.') }}</span></x-crawls.panel>
        @elseif ($crawl->status === \App\Enums\CrawlStatus::Cancelled)
            <x-crawls.panel tone="warning" icon="exclamation" :title="__('This crawl was cancelled')" :subtitle="__('The pages crawled before that are listed below.')" />
        @endif

        @php
            $duration = $crawl->durationSeconds() !== null ? gmdate('i\m s\s', $crawl->durationSeconds()) : '—';
            $startedBy = $crawl->starter?->name ?? ($crawl->trigger === \App\Enums\CrawlTrigger::Scheduled ? __('Schedule') : '—');
        @endphp
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <x-info-card :label="__('Status')" icon="check-circle" :tone="$crawl->status->color()" :hint="__('Current state of this crawl')"><x-badge :color="$crawl->status->color()">{{ $crawl->status->label() }}</x-badge></x-info-card>
            <x-info-card :label="__('Pages Crawled')" icon="globe" tone="info" :hint="__('Pages fetched successfully')">{{ $crawl->pages_crawled }}</x-info-card>
            <x-info-card :label="__('Errors')" icon="exclamation" :tone="$crawl->errors_count > 0 ? 'danger' : 'success'" :hint="$crawl->errors_count > 0 ? __('Pages that could not be read') : __('No problems found')">{{ $crawl->errors_count }}</x-info-card>
            <x-info-card :label="__('Duration')" icon="chart" tone="warning" :hint="__('Total crawl time')">{{ $duration }}</x-info-card>
            <x-info-card :label="__('Started By')" icon="user" tone="neutral" :hint="($crawl->started_at ?? $crawl->created_at)->format('Y-m-d H:i')">{{ $startedBy }}</x-info-card>
        </dl>

        @if ($crawl->status === \App\Enums\CrawlStatus::Completed)
            @php
                $audit = $crawl->analysis_status;
                $auditDone = $audit === \App\Enums\AnalysisStatus::Completed;
                $auditTone = $auditDone ? \App\Models\CrawlScore::tone($crawl->score?->overall) : ($audit === \App\Enums\AnalysisStatus::Failed ? 'danger' : 'neutral');
                $auditText = match (true) {
                    $auditDone => __('Health score :score / 100 with :n open issues.', ['score' => $crawl->score?->overall ?? 'n/a', 'n' => $crawl->score?->counts['open'] ?? 0]),
                    $audit === \App\Enums\AnalysisStatus::Failed => __('The audit of this crawl failed.'),
                    $audit?->isActive() === true => __('The audit is running.'),
                    default => __('This crawl has not been audited yet.'),
                };
            @endphp
            <x-crawls.panel :tone="$auditTone" icon="shield-check" :title="__('Technical Audit')" :subtitle="$auditText">
                <a class="btn-primary inline-flex" href="{{ route('audit.overview', [$project, 'crawl' => $crawl->id]) }}"><x-icon name="shield-check" class="h-5 w-5" />{{ __('View audit') }}</a>
            </x-crawls.panel>
        @endif

        @if ($crawl->warnings)
            <x-crawls.panel tone="info" icon="document" :title="__('Notes from the Crawl')" :subtitle="__('Things the crawler noticed while reading your site.')">
                <ul class="list-disc space-y-1 ps-5 text-muted">@foreach ($crawl->warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
            </x-crawls.panel>
        @endif

        @if ($comparison)
            <x-crawls.panel tone="success" icon="chart" :title="__('Changes since crawl #:id', ['id' => $comparison['previous']->id])" :subtitle="__('How this crawl differs from the previous completed one.')">
                <dl class="grid gap-4 sm:grid-cols-3">
                    @foreach (['new' => __('New pages'), 'removed' => __('Removed pages'), 'changed' => __('Changed pages')] as $key => $label)
                        <div class="min-w-0 rounded-xl border border-line bg-surface p-4">
                            <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ $label }}</dt>
                            <dd class="mt-1 text-2xl font-bold text-ink">{{ $comparison[$key]['count'] }}</dd>
                            @if ($comparison[$key]['count'] > 0)
                                <ul class="mt-2 space-y-1 text-xs text-muted">
                                    @foreach ($comparison[$key]['sample']->take(5) as $p)<li class="break-all" title="{{ $p->url }}">{{ $p->url }}</li>@endforeach
                                    @if ($comparison[$key]['count'] > 5)<li>{{ __('and :n more', ['n' => $comparison[$key]['count'] - 5]) }}</li>@endif
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </dl>
            </x-crawls.panel>
        @endif

        @php
            $sortLink = fn (string $col) => route('crawls.show', [$project, $crawl] + array_merge(request()->query(), ['sort' => $col, 'dir' => $sort === $col && $direction === 'asc' ? 'desc' : 'asc']));
            $field = 'mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted';
        @endphp
        <div class="card overflow-hidden" data-keep-scroll>
            <form method="GET" action="{{ route('crawls.show', [$project, $crawl]) }}" role="search" class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                @foreach ($carry as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                {{-- Row 1: Search, Status, Indexable, Depth --}}
                <div class="min-w-0">
                    <label for="q" class="{{ $field }}">{{ __('Search') }}</label>
                    <x-text-input id="q" name="q" icon="search" :value="$filters['q']" :placeholder="__('URL or title')" class="w-full" />
                </div>
                <div class="min-w-0">
                    <label for="status" class="{{ $field }}">{{ __('Status') }}</label>
                    <select id="status" name="status" class="input"><option value="">{{ __('All Statuses') }}</option>
                        @foreach (['2xx' => '2xx OK', '3xx' => '3xx Redirect', '4xx' => '4xx Client error', '5xx' => '5xx Server error', 'error' => __('Fetch error'), 'blocked' => __('Blocked by robots.txt')] as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="indexable" class="{{ $field }}">{{ __('Indexable') }}</label>
                    <select id="indexable" name="indexable" class="input"><option value="">{{ __('All Pages') }}</option><option value="yes" @selected($filters['indexable'] === 'yes')>{{ __('Indexable') }}</option><option value="no" @selected($filters['indexable'] === 'no')>{{ __('Not indexable') }}</option></select>
                </div>
                <div class="min-w-0">
                    <label for="depth" class="{{ $field }}">{{ __('Depth') }}</label>
                    <x-text-input id="depth" name="depth" type="number" min="0" :value="$filters['depth']" :placeholder="__('All Depths')" class="w-full" />
                </div>
                {{-- Row 2: Sitemap, Orphan, and the actions on the right, on the same line as the fields --}}
                <div class="min-w-0">
                    <label for="sitemap" class="{{ $field }}">{{ __('Sitemap') }}</label>
                    <select id="sitemap" name="sitemap" class="input"><option value="">{{ __('All Pages') }}</option><option value="yes" @selected($filters['sitemap'] === 'yes')>{{ __('In sitemap') }}</option><option value="no" @selected($filters['sitemap'] === 'no')>{{ __('Not in sitemap') }}</option></select>
                </div>
                <div class="min-w-0">
                    <label for="orphan" class="{{ $field }}">{{ __('Orphan') }}</label>
                    <select id="orphan" name="orphan" class="input"><option value="">{{ __('All Pages') }}</option><option value="yes" @selected($filters['orphan'] === 'yes')>{{ __('Orphan pages') }}</option><option value="no" @selected($filters['orphan'] === 'no')>{{ __('Not orphan') }}</option></select>
                </div>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 sm:col-span-2 lg:justify-end">
                    <button class="btn-primary h-[2.625rem]" type="submit"><x-icon name="search" class="h-5 w-5" />{{ __('Apply Filters') }}</button>
                    <a href="{{ route('crawls.show', [$project, $crawl] + $carry) }}" class="inline-flex h-[2.625rem] items-center gap-1.5 whitespace-nowrap text-sm font-medium text-muted transition hover:text-ink focus:outline-none focus-visible:underline"><x-icon name="reset" class="h-4 w-4" />{{ __('Reset Filters') }}</a>
                </div>
            </form>

            <div class="border-t border-line pb-1">
                <x-crawls.section-head :title="__('Crawl Entries')" :subtitle="__('Review the pages discovered during the selected crawl.')">
                    @foreach (['2xx' => 'success', '3xx' => 'info', '4xx' => 'danger', '5xx' => 'danger', 'error' => 'danger', 'blocked' => 'warning'] as $bucket => $color)
                        @if (($statusCounts[$bucket] ?? 0) > 0)
                            <a href="{{ route('crawls.show', [$project, $crawl, 'status' => $bucket] + $carry) }}"><x-badge :color="$color">{{ $bucket === 'error' ? __('Fetch errors') : ($bucket === 'blocked' ? __('Blocked by robots.txt') : $bucket) }}: {{ $statusCounts[$bucket] }}</x-badge></a>
                        @endif
                    @endforeach
                </x-crawls.section-head>
            </div>

            <div class="table-scroll mt-4 border-t border-line">
                <table class="w-full min-w-[86rem] table-fixed text-sm">
                    <colgroup><col style="width: 24rem"><col style="width: 7rem"><col style="width: 5.5rem"><col style="width: 20rem"><col style="width: 6rem"><col style="width: 8rem"><col style="width: 9rem"><col style="width: 11rem"><col style="width: 6rem"></colgroup>
                    <thead class="table-head">
                        <tr>
                            @foreach ([['url', __('URL'), false], ['status_code', __('Status'), false], ['depth', __('Depth'), true], ['title', __('Title'), false], ['word_count', __('Words'), true], ['inbound_links', __('Inbound Links'), true], ['response_time_ms', __('Response Time'), true]] as [$col, $label, $numeric])
                                <th scope="col" class="whitespace-nowrap px-4 py-3.5 {{ $numeric ? 'text-right' : 'text-left' }}" @if ($sort === $col) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    <a href="{{ $sortLink($col) }}" class="inline-flex items-center gap-1 hover:text-ink">{{ $label }}<span aria-hidden="true" class="w-3 text-[10px]">{{ $sort === $col ? ($direction === 'asc' ? '▲' : '▼') : '' }}</span></a>
                                </th>
                            @endforeach
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-left">{{ __('Flags') }}</th>
                            <th scope="col" class="sticky right-0 border-l border-line bg-canvas px-4 py-3.5 text-center">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pages as $p)
                            @php($notIndexable = ! $p->is_indexable && ! $p->blocked_by_robots && $p->status_code >= 200 && $p->status_code < 300)
                            <tr class="table-row group align-top transition hover:bg-canvas">
                                <td class="px-4 py-3"><a class="link break-all" href="{{ route('crawls.pages.show', [$project, $crawl, $p, 'back' => \App\Support\BackLink::current()]) }}">{{ $p->url }}</a></td>
                                <td class="px-4 py-3">
                                    @if ($p->blocked_by_robots)<x-badge color="warning">{{ __('Blocked') }}</x-badge>
                                    @elseif ($p->status_code === null)<x-badge color="danger">{{ str_replace('_', ' ', $p->fetch_error ?? 'error') }}</x-badge>
                                    @else<x-badge :color="$p->status_code >= 400 ? 'danger' : ($p->status_code >= 300 ? 'info' : 'success')">{{ $p->status_code }}</x-badge>@endif
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-ink">{{ $p->depth }}</td>
                                <td class="break-words px-4 py-3 text-ink">{{ $p->title ?? '—' }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-ink">{{ $p->word_count }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-ink">{{ $p->inbound_links }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-muted">{{ $p->response_time_ms !== null ? $p->response_time_ms.' ms' : '—' }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        @if ($notIndexable)<x-badge color="neutral">{{ __('Not indexable') }}</x-badge>@endif
                                        @if ($p->in_sitemap)<x-badge color="neutral">{{ __('Sitemap') }}</x-badge>@endif
                                        @if ($p->is_orphan)<x-badge color="warning">{{ __('Orphan') }}</x-badge>@endif
                                        @if (! ($notIndexable || $p->in_sitemap || $p->is_orphan))<span class="text-muted">—</span>@endif
                                    </div>
                                </td>
                                <td class="sticky right-0 border-l border-line bg-surface px-2 py-1 text-center transition group-hover:bg-canvas">
                                    <x-crawls.kebab :label="__('Actions for :url', ['url' => $p->url])">
                                        <x-crawls.menu-item :href="route('crawls.pages.show', [$project, $crawl, $p, 'back' => \App\Support\BackLink::current()])" icon="eye">{{ __('View Details') }}</x-crawls.menu-item>
                                        <x-crawls.menu-item :href="$p->url" icon="external" target="_blank" rel="noopener noreferrer">{{ __('Open Page') }}</x-crawls.menu-item>
                                    </x-crawls.kebab>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-row"><td colspan="9" class="px-5 py-10 text-center text-muted">{{ $crawl->status->isActive() ? __('Pages will appear here as they are crawled.') : __('No pages match these filters.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($pages->hasPages())<div class="border-t border-line px-5 py-3">{{ $pages->links() }}</div>@endif
        </div>
        <x-crawls.keep-scroll />
    </div>
</x-app-layout>
