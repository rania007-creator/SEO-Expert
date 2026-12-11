<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-4">
            <x-crawls.back-link :href="$backUrl" />
            <div class="min-w-0 flex-1">
                <x-page-header :title="$rule->title()" :subtitle="__('Crawl #:id', ['id' => $crawl->id])" icon="exclamation">
                    <x-audit.export-menu :csv="route('audit.export', [$project, 'crawl' => $crawl->id, 'rule' => $rule->code()])" :json="route('audit.export', [$project, 'crawl' => $crawl->id, 'rule' => $rule->code(), 'format' => 'json'])" />
                </x-page-header>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-3">
            <x-crawls.panel tone="info" icon="search" :title="__('What is this?')" class="lg:col-span-1"><p class="text-ink">{{ $rule->explanation() }}</p>
                <p class="mt-3 text-xs text-muted">{{ $rule->group()->label() }} · {{ __('Default severity') }}: <x-badge :color="$rule->severity()->color()">{{ $rule->severity()->label() }}</x-badge></p></x-crawls.panel>
            <x-crawls.panel tone="warning" icon="exclamation" :title="__('Why it matters')" class="lg:col-span-1"><p class="text-ink">{{ $rule->whyItMatters() }}</p></x-crawls.panel>
            <x-crawls.panel tone="success" icon="check-circle" :title="__('How to fix it')" class="lg:col-span-1">
                <ol class="list-decimal space-y-1.5 ps-5 text-ink">@foreach ($rule->howToFix() as $step)<li>{{ $step }}</li>@endforeach</ol>
            </x-crawls.panel>
        </div>

        {{-- Rule-based recommendation (guide M4.7): shown whether or not the AI assistant is available. --}}
        <x-crawls.panel tone="neutral" icon="pencil" :title="__('Suggested fix')" :subtitle="__('A template to adapt for each affected page. Replace the parts in angle brackets.')">
            <p class="rounded-xl border border-line bg-canvas p-3 text-ink">{{ $rule->fallback()['template'] }}</p>
        </x-crawls.panel>

        <dl class="grid gap-4 sm:grid-cols-3">
            <x-info-card :label="__('Open')" icon="exclamation" :tone="$counts['open'] > 0 ? 'warning' : 'success'" :hint="__('Still to fix')">{{ $counts['open'] }}</x-info-card>
            <x-info-card :label="__('Ignored')" icon="eye-off" tone="neutral" :hint="__('Accepted by your team')">{{ $counts['ignored'] }}</x-info-card>
            <x-info-card :label="__('Fixed')" icon="check-circle" tone="success" :hint="__('Gone in a later crawl')">{{ $counts['fixed'] }}</x-info-card>
        </dl>

        @php($field = 'mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted')
        <div class="card overflow-hidden" data-keep-scroll>
            <form method="GET" action="{{ route('audit.rule', [$project, $rule->code()]) }}" role="search" class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                <input type="hidden" name="crawl" value="{{ $crawl->id }}">
                @foreach ($origin as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                <div class="min-w-0"><label for="q" class="{{ $field }}">{{ __('Search') }}</label><x-text-input id="q" name="q" icon="search" :value="$filters['q']" :placeholder="__('URL')" class="w-full" onchange="this.form.requestSubmit()" /></div>
                <div class="min-w-0"><label for="severity" class="{{ $field }}">{{ __('Severity') }}</label>
                    <select id="severity" name="severity" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Severities') }}</option>@foreach ($severities as $s)<option value="{{ $s->value }}" @selected($filters['severity'] === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
                <div class="min-w-0"><label for="status" class="{{ $field }}">{{ __('Status') }}</label>
                    <select id="status" name="status" class="input" onchange="this.form.requestSubmit()"><option value="">{{ __('All Statuses') }}</option>@foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 lg:justify-end">
                    <noscript><button class="btn-primary h-[2.625rem]" type="submit"><x-icon name="search" class="h-5 w-5" />{{ __('Apply Filters') }}</button></noscript>
                    <a href="{{ route('audit.rule', [$project, $rule->code(), 'crawl' => $crawl->id] + $origin) }}" class="inline-flex h-[2.625rem] items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><x-icon name="reset" class="h-4 w-4" />{{ __('Reset Filters') }}</a>
                </div>
            </form>

            <div class="border-t border-line pb-1">
                <x-crawls.section-head :title="__('Affected Pages')" :subtitle="__('Every place where this issue was found, with the evidence.')">
                    @if ($canManage)
                        <div class="flex flex-wrap gap-2">
                            @if ($counts['open'] > 0)
                                <form method="POST" action="{{ route('audit.rule.bulk', [$project, $rule->code(), 'crawl' => $crawl->id]) }}" class="flex flex-wrap items-center gap-2" x-data="{ open: false }">
                                    @csrf <input type="hidden" name="action" value="ignore">
                                    <button type="button" class="btn-secondary" x-show="! open" @click="open = true">{{ __('Ignore all') }}</button>
                                    <template x-if="open"><span class="flex flex-wrap items-center gap-2">
                                        <label class="sr-only" for="bulk-reason">{{ __('Reason') }}</label>
                                        <input id="bulk-reason" name="reason" required minlength="3" maxlength="500" class="input w-64" placeholder="{{ __('Reason for ignoring') }}">
                                        <button class="btn-primary" type="submit">{{ __('Confirm') }}</button></span></template>
                                </form>
                            @endif
                            @if ($counts['ignored'] > 0)
                                <form method="POST" action="{{ route('audit.rule.bulk', [$project, $rule->code(), 'crawl' => $crawl->id]) }}">@csrf <input type="hidden" name="action" value="reopen"><button class="btn-secondary" type="submit">{{ __('Reopen all ignored') }}</button></form>
                            @endif
                        </div>
                    @endif
                </x-crawls.section-head>
            </div>
            <ul class="mt-4 divide-y divide-line border-t border-line text-sm">
                @forelse ($issues as $issue)
                    <li class="space-y-3 px-5 py-4" x-data="{ ignoring: false }">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                @if ($issue->page)
                                    <a class="link break-all font-medium" href="{{ route('crawls.pages.show', [$project, $crawl, $issue->page, 'back' => \App\Support\BackLink::current()]) }}">{{ $issue->evidence['url'] ?? $issue->page->url }}</a>
                                @else
                                    <span class="break-all font-medium text-ink">{{ $issue->evidence['url'] ?? __('Whole website') }}</span>
                                @endif
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <x-badge :color="$issue->severity->color()">{{ $issue->severity->label() }}</x-badge>
                                    <x-badge :color="$issue->status->color()">{{ $issue->status->label() }}</x-badge>
                                    @if ($issue->is_regression)<x-badge color="warning">{{ __('Regressed') }}</x-badge>@endif
                                </div>
                            </div>
                            @if ($canManage)
                                <div class="shrink-0">
                                    @if ($issue->status === \App\Enums\IssueStatus::Open)
                                        <button type="button" class="btn-secondary" x-show="! ignoring" @click="ignoring = true">{{ __('Ignore') }}</button>
                                    @elseif ($issue->status === \App\Enums\IssueStatus::Ignored)
                                        <form method="POST" action="{{ route('audit.issues.reopen', [$project, $issue]) }}">@csrf<button class="btn-secondary" type="submit">{{ __('Reopen') }}</button></form>
                                    @endif
                                </div>
                            @endif
                        </div>
                        @if ($canManage && $issue->status === \App\Enums\IssueStatus::Open)
                            <form method="POST" action="{{ route('audit.issues.ignore', [$project, $issue]) }}" x-show="ignoring" x-cloak class="flex flex-wrap items-center gap-2" style="display: none;">
                                @csrf
                                <label class="sr-only" for="reason-{{ $issue->id }}">{{ __('Reason') }}</label>
                                <input id="reason-{{ $issue->id }}" name="reason" required minlength="3" maxlength="500" class="input w-full sm:w-96" placeholder="{{ __('Why is this acceptable?') }}">
                                <button class="btn-primary" type="submit">{{ __('Ignore issue') }}</button>
                                <button class="btn-secondary" type="button" @click="ignoring = false">{{ __('Cancel') }}</button>
                            </form>
                        @endif
                        @if ($issue->status === \App\Enums\IssueStatus::Ignored && $issue->ignore_reason)
                            <p class="text-xs text-muted">{{ __('Ignored') }}: {{ $issue->ignore_reason }}</p>
                        @endif
                        @include('audit._evidence', ['issue' => $issue])
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-muted">{{ __('No issues match these filters.') }}</li>
                @endforelse
            </ul>
            @if ($issues->hasPages())<div class="border-t border-line px-5 py-3">{{ $issues->links() }}</div>@endif
        </div>
        <x-crawls.keep-scroll />
    </div>
</x-app-layout>
