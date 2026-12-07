<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Audit Issues')" :subtitle="$project->domain" icon="exclamation">
            @if ($crawl)
                <x-audit.export-menu :csv="route('audit.export', [$project, 'crawl' => $crawl->id] + array_filter($filters))" :json="route('audit.export', [$project, 'crawl' => $crawl->id, 'format' => 'json'] + array_filter($filters))" />
            @endif
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-audit.tabs :project="$project" :crawl="$crawl" />

        @if ($crawl === null)
            <x-crawls.panel tone="neutral" icon="search" :title="__('No audit yet')" :subtitle="__('Run a crawl first. Its issues will be listed here.')">
                <a href="{{ route('crawls.index', $project) }}" class="btn-primary inline-flex"><x-icon name="search" class="h-5 w-5" />{{ __('Go to crawls') }}</a>
            </x-crawls.panel>
        @else
            @php
                $field = 'mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted';
                $sortLink = fn (string $col) => route('audit.issues', [$project] + array_merge(request()->query(), ['sort' => $col, 'dir' => $sort === $col && $direction === 'asc' ? 'desc' : 'asc']));
            @endphp
            <div class="card overflow-hidden" data-keep-scroll>
                <form method="GET" action="{{ route('audit.issues', $project) }}" role="search" class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                    <input type="hidden" name="crawl" value="{{ $crawl->id }}">
                    <div class="min-w-0">
                        <label for="q" class="{{ $field }}">{{ __('Search') }}</label>
                        <x-text-input id="q" name="q" icon="search" :value="$filters['q']" :placeholder="__('URL')" class="w-full" onchange="this.form.requestSubmit()" />
                    </div>
                    <div class="min-w-0">
                        <label for="severity" class="{{ $field }}">{{ __('Severity') }}</label>
                        <select id="severity" name="severity" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Severities') }}</option>
                            @foreach ($severities as $s)<option value="{{ $s->value }}" @selected($filters['severity'] === $s->value)>{{ $s->label() }}</option>@endforeach</select>
                    </div>
                    <div class="min-w-0">
                        <label for="group" class="{{ $field }}">{{ __('Group') }}</label>
                        <select id="group" name="group" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Groups') }}</option>
                            @foreach ($groups as $g)<option value="{{ $g->value }}" @selected($filters['group'] === $g->value)>{{ $g->label() }}</option>@endforeach</select>
                    </div>
                    <div class="min-w-0">
                        <label for="status" class="{{ $field }}">{{ __('Status') }}</label>
                        <select id="status" name="status" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Statuses') }}</option>
                            @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>@endforeach</select>
                    </div>
                    <div class="min-w-0">
                        <label for="rule" class="{{ $field }}">{{ __('Issue Type') }}</label>
                        <select id="rule" name="rule" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Types') }}</option>
                            @foreach ($registry->all() as $code => $r)<option value="{{ $code }}" @selected($filters['rule'] === $code)>{{ $r->title() }}</option>@endforeach</select>
                    </div>
                    <div class="min-w-0">
                        <label for="change" class="{{ $field }}">{{ __('Change') }}</label>
                        <select id="change" name="change" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Issues') }}</option>
                            <option value="new" @selected($filters['change'] === 'new')>{{ __('New since last crawl') }}</option>
                            <option value="regressed" @selected($filters['change'] === 'regressed')>{{ __('Regressed') }}</option></select>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 sm:col-span-2 lg:justify-end">
                        <noscript><button class="btn-primary h-[2.625rem]" type="submit"><x-icon name="search" class="h-5 w-5" />{{ __('Apply Filters') }}</button></noscript>
                        <a href="{{ route('audit.issues', [$project, 'crawl' => $crawl->id]) }}" class="inline-flex h-[2.625rem] items-center gap-1.5 whitespace-nowrap text-sm font-medium text-muted transition hover:text-ink focus:outline-none focus-visible:underline"><x-icon name="reset" class="h-4 w-4" />{{ __('Reset Filters') }}</a>
                    </div>
                </form>

                <div class="border-t border-line pb-1">
                    <x-crawls.section-head :title="__('Issue Types')" :subtitle="__('Crawl #:id, grouped by what is wrong. Open a type to see every affected page.', ['id' => $crawl->id])" />
                </div>

                @if ($crawl->analysis_status !== \App\Enums\AnalysisStatus::Completed)
                    <p class="border-t border-line px-5 py-10 text-center text-muted">{{ __('This crawl has not been audited yet. Open the audit overview to start it.') }}</p>
                @else
                    <div class="table-scroll mt-4 border-t border-line">
                        <table class="min-w-full text-sm">
                            <thead class="table-head"><tr>
                                <th scope="col" class="px-5 py-3.5" @if ($sort === 'rule') aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif><a href="{{ $sortLink('rule') }}" class="hover:text-ink">{{ __('Issue') }}</a></th>
                                <th scope="col" class="px-5 py-3.5">{{ __('Group') }}</th>
                                <th scope="col" class="px-5 py-3.5" @if ($sort === 'severity') aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif><a href="{{ $sortLink('severity') }}" class="hover:text-ink">{{ __('Severity') }}</a></th>
                                <th scope="col" class="px-5 py-3.5 text-right" @if ($sort === 'affected') aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif><a href="{{ $sortLink('affected') }}" class="hover:text-ink">{{ __('Affected') }}</a></th>
                                <th scope="col" class="px-5 py-3.5 text-right">{{ __('Open') }}</th>
                                <th scope="col" class="px-5 py-3.5 text-right">{{ __('Ignored') }}</th>
                            </tr></thead>
                            <tbody>
                                @forelse ($rules as $row)
                                    @php($rule = $registry->has($row->rule_code) ? $registry->get($row->rule_code) : null)
                                    @php($sev = \App\Enums\IssueSeverity::cases()[$row->severity_rank - 1])
                                    <tr class="table-row transition hover:bg-canvas">
                                        <td class="px-5 py-3.5"><a class="link break-words font-medium" href="{{ route('audit.rule', [$project, $row->rule_code, 'crawl' => $crawl->id, 'back' => \App\Support\BackLink::current()]) }}">{{ $rule?->title() ?? $row->rule_code }}</a>
                                            @if ($row->regressed_count > 0)<div class="mt-1 text-xs"><x-badge color="warning">{{ __(':n regressed', ['n' => $row->regressed_count]) }}</x-badge></div>@endif</td>
                                        <td class="whitespace-nowrap px-5 py-3.5 text-muted">{{ $row->group->label() }}</td>
                                        <td class="px-5 py-3.5"><x-badge :color="$sev->color()">{{ $sev->label() }}</x-badge></td>
                                        <td class="px-5 py-3.5 text-right tabular-nums text-ink">{{ $row->affected_pages }}</td>
                                        <td class="px-5 py-3.5 text-right tabular-nums text-ink">{{ $row->open_count }}</td>
                                        <td class="px-5 py-3.5 text-right tabular-nums text-muted">{{ $row->ignored_count }}</td>
                                    </tr>
                                @empty
                                    <tr class="table-row"><td colspan="6" class="px-5 py-10 text-center text-muted">{{ array_filter($filters) !== [] ? __('No issues match these filters.') : __('No issues found. Your site passed every check.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($rules->hasPages())<div class="border-t border-line px-5 py-3">{{ $rules->links() }}</div>@endif
                @endif
            </div>
            <x-crawls.keep-scroll />
        @endif
    </div>
</x-app-layout>
