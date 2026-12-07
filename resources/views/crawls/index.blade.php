<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Crawl & Audit')" :subtitle="$project->domain" icon="search" /></x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <x-audit.tabs :project="$project" />

        @if ($active)
            <x-crawls.progress :project="$project" :crawl="$active" />
        @else
            @can('manage', $project)
                <form method="POST" action="{{ route('crawls.store', $project) }}">
                    @csrf
                    <x-crawls.panel tone="info" icon="search" :title="__('Start a Crawl')" :subtitle="__('The crawler reads your pages the way a search engine does. It follows robots.txt, waits between requests and never leaves your website.')">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-input-label for="max_pages" :value="__('Maximum pages')" />
                                <x-text-input id="max_pages" name="max_pages" type="number" min="1" :max="$pageCap" class="mt-1.5 block w-full" :value="old('max_pages', min($defaults['pages'], $pageCap))" required />
                                <p class="mt-1 text-xs text-muted">{{ __('Up to :max pages.', ['max' => $pageCap]) }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('max_pages')" />
                            </div>
                            <div>
                                <x-input-label for="max_depth" :value="__('Maximum depth')" />
                                <x-text-input id="max_depth" name="max_depth" type="number" min="0" :max="$depthCap" class="mt-1.5 block w-full" :value="old('max_depth', min($defaults['depth'], $depthCap))" required />
                                <p class="mt-1 text-xs text-muted">{{ __('Clicks from the home page. Up to :max.', ['max' => $depthCap]) }}
                                    <x-term :text="__('Depth is how many links a visitor must follow from the home page to reach a page. Important pages should be within 3 clicks.')" /></p>
                                <x-input-error class="mt-2" :messages="$errors->get('max_depth')" />
                            </div>
                        </div>
                        <div class="mt-4 space-y-2.5">
                            <label class="flex items-center gap-3 text-sm text-ink">
                                <input type="checkbox" name="include_sitemap" value="1" class="checkbox" @checked(old('include_sitemap', '1'))>
                                {{ __('Also crawl pages listed in sitemap.xml') }}
                            </label>
                            <label class="flex items-center gap-3 text-sm text-muted">
                                <input type="checkbox" class="checkbox" checked disabled>
                                {{ __('Respect robots.txt (always on)') }}
                            </label>
                        </div>
                        <x-primary-button class="mt-5">{{ __('Start crawl') }}</x-primary-button>
                    </x-crawls.panel>
                </form>
            @else
                <x-crawls.panel tone="neutral" icon="lock" :title="__('Crawling is limited to managers')" :subtitle="__('Only the project owner and SEO managers can start a crawl.')" />
            @endcan
        @endif

        @php($field = 'mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted')
        <div class="card overflow-hidden" data-keep-scroll>
            <form method="GET" action="{{ route('crawls.index', $project) }}" role="search" novalidate
                  x-data="{
                      from: @js($rawDates['from']), to: @js($rawDates['to']), today: @js(now()->format('Y-m-d')),
                      get fromError() { return this.from && this.from > this.today ? @js(__('From date cannot be in the future.')) : ''; },
                      get toError() {
                          if (this.to && this.to > this.today) return @js(__('To date cannot be in the future.'));
                          if (this.from && this.to && this.to < this.from) return @js(__('To date cannot be earlier than From date.'));
                          return '';
                      }
                  }"
                  @submit="if (fromError || toError) $event.preventDefault()"
                  class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-12 lg:items-start">
                <div class="lg:col-span-3">
                    <label for="status" class="{{ $field }}">{{ __('Status') }}</label>
                    <select id="status" name="status" class="input"><option value="">{{ __('All Statuses') }}</option>
                        @foreach ($statuses as $st)<option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>@endforeach
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="trigger" class="{{ $field }}">{{ __('Started By') }}</label>
                    <select id="trigger" name="trigger" class="input"><option value="">{{ __('Everyone') }}</option>
                        @foreach ($triggers as $tr)<option value="{{ $tr->value }}" @selected($filters['trigger'] === $tr->value)>{{ $tr === \App\Enums\CrawlTrigger::Scheduled ? __('Schedule') : __('A team member') }}</option>@endforeach
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="from" class="{{ $field }}">{{ __('From Date') }}</label>
                    <x-text-input id="from" name="from" type="date" x-model="from" :max="now()->format('Y-m-d')" x-bind:class="fromError ? 'border-danger' : ''" :value="$rawDates['from']" class="w-full" aria-describedby="from-error" />
                    <p id="from-error" class="mt-1.5 text-xs font-medium text-danger" role="alert" x-show="fromError" x-text="fromError" @if (! $dateErrors['from']) style="display: none" @endif>{{ $dateErrors['from'] }}</p>
                </div>
                <div class="lg:col-span-3">
                    <label for="to" class="{{ $field }}">{{ __('To Date') }}</label>
                    <x-text-input id="to" name="to" type="date" x-model="to" :max="now()->format('Y-m-d')" x-bind:min="from || null" x-bind:class="toError ? 'border-danger' : ''" :value="$rawDates['to']" class="w-full" aria-describedby="to-error" />
                    <p id="to-error" class="mt-1.5 text-xs font-medium text-danger" role="alert" x-show="toError || @js((bool) $dateErrors['to'])" x-text="toError || @js($dateErrors['to'])" @if (! $dateErrors['to']) style="display: none" @endif>{{ $dateErrors['to'] }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-4 sm:col-span-2 lg:col-span-12">
                    <button class="btn-primary" type="submit"><x-icon name="search" class="h-5 w-5" />{{ __('Apply Filters') }}</button>
                    <a href="{{ route('crawls.index', $project) }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted transition hover:text-ink focus:outline-none focus-visible:underline"><x-icon name="reset" class="h-4 w-4" />{{ __('Reset Filters') }}</a>
                </div>
            </form>

            <div class="border-t border-line pb-1">
                <x-crawls.section-head :title="__('Crawl History')" :subtitle="__('View previous crawling activities and their results.')" />
            </div>
            <div class="table-scroll mt-4 border-t border-line">
                <table class="min-w-full text-sm">
                    <thead class="table-head">
                        <tr>
                            <th scope="col" class="whitespace-nowrap px-5 py-3.5">{{ __('Started') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th>
                            <th scope="col" class="px-5 py-3.5 text-right">{{ __('Pages') }}</th>
                            <th scope="col" class="px-5 py-3.5 text-right">{{ __('Errors') }}</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3.5">{{ __('Duration') }}</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3.5">{{ __('Started By') }}</th>
                            <th scope="col" class="w-16 px-5 py-3.5 text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($crawls as $c)
                            <tr class="table-row transition hover:bg-canvas">
                                <td class="whitespace-nowrap px-5 py-3.5 text-ink">{{ ($c->started_at ?? $c->created_at)->format('Y-m-d H:i') }}</td>
                                <td class="px-5 py-3.5"><x-badge :color="$c->status->color()">{{ $c->status->label() }}</x-badge></td>
                                <td class="px-5 py-3.5 text-right tabular-nums text-ink">{{ $c->pages_crawled }}</td>
                                <td class="px-5 py-3.5 text-right tabular-nums text-ink">{{ $c->errors_count }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-muted">{{ $c->durationSeconds() !== null ? gmdate('i\m s\s', $c->durationSeconds()) : '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-muted">{{ $c->starter?->name ?? ($c->trigger === \App\Enums\CrawlTrigger::Scheduled ? __('Schedule') : '—') }}</td>
                                <td class="px-5 py-2 text-right">
                                    <x-crawls.kebab :label="__('Actions for crawl #:id', ['id' => $c->id])">
                                        <x-crawls.menu-item :href="route('crawls.show', [$project, $c])" icon="eye">{{ __('View Crawl') }}</x-crawls.menu-item>
                                        <x-crawls.menu-item :href="route('crawls.export', [$project, $c])" icon="table">{{ __('Export CSV') }}</x-crawls.menu-item>
                                        <x-crawls.menu-item :href="route('crawls.export.pdf', [$project, $c])" icon="document">{{ __('Export PDF') }}</x-crawls.menu-item>
                                        @if ($c->status->isActive())
                                            @can('manage', $project)
                                                <form method="POST" action="{{ route('crawls.cancel', [$project, $c]) }}" onsubmit="return confirm(@js(__('Cancel this crawl? The pages crawled so far are kept.')))" class="mt-1 border-t border-line pt-1">
                                                    @csrf
                                                    <x-crawls.menu-item as="button" icon="x" :danger="true">{{ __('Cancel Crawl') }}</x-crawls.menu-item>
                                                </form>
                                            @endcan
                                        @endif
                                    </x-crawls.kebab>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-row"><td colspan="7" class="px-5 py-10 text-center text-muted">{{ array_filter($filters) !== [] ? __('No crawls match these filters.') : __('No crawls yet. Start your first crawl to see how search engines read your site.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($crawls->hasPages())<div class="border-t border-line px-5 py-3">{{ $crawls->links() }}</div>@endif
        </div>
        <x-crawls.keep-scroll />
    </div>
</x-app-layout>
