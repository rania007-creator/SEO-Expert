<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Crawl #:id', ['id' => $crawl->id])" :subtitle="$project->domain" icon="search">
            <a class="btn-secondary" href="{{ route('crawls.index', $project) }}"><x-icon name="arrow-left" class="h-5 w-5" />{{ __('All crawls') }}</a>
            <a class="btn-secondary" href="{{ route('crawls.export', [$project, $crawl]) }}"><x-icon name="arrow-right" class="h-5 w-5" />{{ __('Export CSV') }}</a>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @if ($crawl->status->isActive())
            <x-crawls.progress :project="$project" :crawl="$crawl" />
        @endif

        @if ($crawl->status === \App\Enums\CrawlStatus::Failed)
            <div class="alert flex items-start gap-2 text-sm" style="--badge-color: var(--color-danger)" role="alert"><x-icon name="exclamation" class="mt-0.5 h-5 w-5 shrink-0 text-danger" /><span>{{ $crawl->error_message ?? __('The crawl failed.') }}</span></div>
        @elseif ($crawl->status === \App\Enums\CrawlStatus::Cancelled)
            <div class="alert flex items-start gap-2 text-sm" style="--badge-color: var(--color-warning)"><x-icon name="exclamation" class="mt-0.5 h-5 w-5 shrink-0 text-warning" /><span>{{ __('This crawl was cancelled. The pages crawled before that are listed below.') }}</span></div>
        @endif

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="card p-5"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Status') }}</dt><dd class="mt-2"><x-badge :color="$crawl->status->color()">{{ $crawl->status->label() }}</x-badge></dd></div>
            <div class="card p-5"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Pages crawled') }}</dt><dd class="mt-2 text-2xl font-bold text-ink">{{ $crawl->pages_crawled }}</dd></div>
            <div class="card p-5"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Errors') }}</dt><dd class="mt-2 text-2xl font-bold text-ink">{{ $crawl->errors_count }}</dd></div>
            <div class="card p-5"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Duration') }}</dt><dd class="mt-2 text-2xl font-bold text-ink">{{ $crawl->durationSeconds() !== null ? gmdate('i\m s\s', $crawl->durationSeconds()) : '—' }}</dd></div>
            <div class="card p-5"><dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Started by') }}</dt><dd class="mt-2 truncate text-lg font-bold text-ink">{{ $crawl->starter?->name ?? ($crawl->trigger === \App\Enums\CrawlTrigger::Scheduled ? __('Schedule') : '—') }}</dd></div>
        </dl>

        @if ($crawl->warnings)
            <div class="card space-y-1 p-5 text-sm">
                <h2 class="font-bold text-ink">{{ __('Notes from the crawl') }}</h2>
                <ul class="list-disc space-y-1 ps-5 text-muted">@foreach ($crawl->warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($comparison)
            <div class="card space-y-4 p-6">
                <h2 class="text-lg font-bold text-ink">{{ __('Changes since crawl #:id', ['id' => $comparison['previous']->id]) }}</h2>
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    @foreach (['new' => __('New pages'), 'removed' => __('Removed pages'), 'changed' => __('Changed pages')] as $key => $label)
                        <div>
                            <dt class="text-muted">{{ $label }}</dt>
                            <dd class="text-2xl font-bold text-ink">{{ $comparison[$key]['count'] }}</dd>
                            @if ($comparison[$key]['count'] > 0)
                                <ul class="mt-2 space-y-1 text-xs text-muted">
                                    @foreach ($comparison[$key]['sample']->take(5) as $p)<li class="truncate" title="{{ $p->url }}">{{ $p->url }}</li>@endforeach
                                    @if ($comparison[$key]['count'] > 5)<li>{{ __('and :n more', ['n' => $comparison[$key]['count'] - 5]) }}</li>@endif
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif

        <div class="card p-4 sm:p-5">
            <div class="mb-3 flex flex-wrap gap-2 text-xs">
                @foreach (['2xx' => 'success', '3xx' => 'info', '4xx' => 'danger', '5xx' => 'danger', 'error' => 'danger', 'blocked' => 'warning'] as $bucket => $color)
                    @if (($statusCounts[$bucket] ?? 0) > 0)
                        <a href="{{ route('crawls.show', [$project, $crawl, 'status' => $bucket]) }}"><x-badge :color="$color">{{ $bucket === 'error' ? __('Fetch errors') : ($bucket === 'blocked' ? __('Blocked by robots.txt') : $bucket) }}: {{ $statusCounts[$bucket] }}</x-badge></a>
                    @endif
                @endforeach
            </div>
            <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-7" role="search">
                <div class="lg:col-span-2">
                    <label for="q" class="sr-only">{{ __('Search by URL or title') }}</label>
                    <x-text-input id="q" name="q" icon="search" :value="$filters['q']" :placeholder="__('Search URL or title')" class="w-full" />
                </div>
                <div><label for="status" class="sr-only">{{ __('Status') }}</label>
                    <select id="status" name="status" class="input"><option value="">{{ __('Any status') }}</option>
                        @foreach (['2xx' => '2xx OK', '3xx' => '3xx Redirect', '4xx' => '4xx Client error', '5xx' => '5xx Server error', 'error' => __('Fetch error'), 'blocked' => __('Blocked by robots.txt')] as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                    </select></div>
                <div><label for="indexable" class="sr-only">{{ __('Indexable') }}</label>
                    <select id="indexable" name="indexable" class="input"><option value="">{{ __('Indexable: any') }}</option><option value="yes" @selected($filters['indexable'] === 'yes')>{{ __('Indexable') }}</option><option value="no" @selected($filters['indexable'] === 'no')>{{ __('Not indexable') }}</option></select></div>
                <div><label for="depth" class="sr-only">{{ __('Depth') }}</label>
                    <x-text-input id="depth" name="depth" type="number" min="0" :value="$filters['depth']" :placeholder="__('Depth')" class="w-full" /></div>
                <div><label for="sitemap" class="sr-only">{{ __('In sitemap') }}</label>
                    <select id="sitemap" name="sitemap" class="input"><option value="">{{ __('Sitemap: any') }}</option><option value="yes" @selected($filters['sitemap'] === 'yes')>{{ __('In sitemap') }}</option><option value="no" @selected($filters['sitemap'] === 'no')>{{ __('Not in sitemap') }}</option></select></div>
                <div class="flex gap-2"><label for="orphan" class="sr-only">{{ __('Orphan') }}</label>
                    <select id="orphan" name="orphan" class="input"><option value="">{{ __('Orphan: any') }}</option><option value="yes" @selected($filters['orphan'] === 'yes')>{{ __('Orphan pages') }}</option><option value="no" @selected($filters['orphan'] === 'no')>{{ __('Not orphan') }}</option></select>
                    <button class="btn-primary" type="submit">{{ __('Filter') }}</button></div>
            </form>
        </div>

        @php
            $sortLink = fn (string $col) => route('crawls.show', [$project, $crawl] + array_merge(request()->query(), ['sort' => $col, 'dir' => $sort === $col && $direction === 'asc' ? 'desc' : 'asc']));
        @endphp
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head">
                        <tr>
                            @foreach ([['url', __('URL')], ['status_code', __('Status')], ['depth', __('Depth')], ['title', __('Title')], ['word_count', __('Words')], ['inbound_links', __('Inbound')], ['response_time_ms', __('Time (ms)')]] as [$col, $label])
                                <th scope="col" class="px-4 py-3.5" @if ($sort === $col) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    <a href="{{ $sortLink($col) }}" class="hover:underline">{{ $label }}@if ($sort === $col) {{ $direction === 'asc' ? '▲' : '▼' }}@endif</a>
                                </th>
                            @endforeach
                            <th scope="col" class="px-4 py-3.5">{{ __('Flags') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pages as $p)
                            <tr class="table-row transition hover:bg-canvas">
                                <td class="max-w-xs px-4 py-3"><a class="link block truncate" title="{{ $p->url }}" href="{{ route('crawls.pages.show', [$project, $crawl, $p]) }}">{{ $p->url }}</a></td>
                                <td class="px-4 py-3">
                                    @if ($p->blocked_by_robots)<x-badge color="warning">{{ __('Blocked') }}</x-badge>
                                    @elseif ($p->status_code === null)<x-badge color="danger">{{ str_replace('_', ' ', $p->fetch_error ?? 'error') }}</x-badge>
                                    @else<x-badge :color="$p->status_code >= 400 ? 'danger' : ($p->status_code >= 300 ? 'info' : 'success')">{{ $p->status_code }}</x-badge>@endif
                                </td>
                                <td class="px-4 py-3 text-ink">{{ $p->depth }}</td>
                                <td class="max-w-xs px-4 py-3 text-ink"><span class="block truncate" title="{{ $p->title }}">{{ $p->title ?? '—' }}</span></td>
                                <td class="px-4 py-3 text-ink">{{ $p->word_count }}</td>
                                <td class="px-4 py-3 text-ink">{{ $p->inbound_links }}</td>
                                <td class="px-4 py-3 text-muted">{{ $p->response_time_ms ?? '—' }}</td>
                                <td class="space-x-1 whitespace-nowrap px-4 py-3">
                                    @if (! $p->is_indexable && ! $p->blocked_by_robots && $p->status_code >= 200 && $p->status_code < 300)<x-badge color="neutral">{{ __('Not indexable') }}</x-badge>@endif
                                    @if ($p->in_sitemap)<x-badge color="neutral">{{ __('Sitemap') }}</x-badge>@endif
                                    @if ($p->is_orphan)<x-badge color="warning">{{ __('Orphan') }}</x-badge>@endif
                                </td>
                            </tr>
                        @empty
                            <tr class="table-row"><td colspan="8" class="px-5 py-10 text-center text-muted">{{ $crawl->status->isActive() ? __('Pages will appear here as they are crawled.') : __('No pages match these filters.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $pages->links() }}
    </div>
</x-app-layout>
