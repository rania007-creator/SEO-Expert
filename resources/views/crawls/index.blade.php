<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Crawl & Audit')" :subtitle="$project->domain" icon="search" /></x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @if (! $project->isVerified())
            <div class="card space-y-2 p-6 text-sm" role="alert">
                <h2 class="text-lg font-bold text-ink">{{ __('Verify your website to start crawling') }}</h2>
                <p class="text-muted">{{ __('We only crawl websites whose ownership has been verified.') }}
                    @if ($project->status === \App\Enums\ProjectStatus::Unverified)
                        {{ __('The verification of this site was lost because the proof could not be found any more.') }}
                    @endif</p>
                @can('administer', $project)
                    <a class="btn-primary" href="{{ route('projects.edit', $project) }}#verification"><x-icon name="shield-check" class="h-5 w-5" />{{ __('Verify website') }}</a>
                @else
                    <p class="text-muted">{{ __('Ask the project owner to verify the website.') }}</p>
                @endcan
            </div>
        @endif

        @if ($active)
            <x-crawls.progress :project="$project" :crawl="$active" />
        @elseif ($project->isVerified())
            @can('manage', $project)
                <form method="POST" action="{{ route('crawls.store', $project) }}" class="card space-y-5 p-6">
                    @csrf
                    <div>
                        <h2 class="text-lg font-bold text-ink">{{ __('Start a crawl') }}</h2>
                        <p class="mt-1 text-sm text-muted">{{ __('The crawler reads your pages the way a search engine does. It follows robots.txt, waits between requests and never leaves your website.') }}</p>
                    </div>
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
                    <label class="flex items-center gap-3 text-sm text-ink">
                        <input type="checkbox" name="include_sitemap" value="1" class="checkbox" @checked(old('include_sitemap', '1'))>
                        {{ __('Also crawl pages listed in sitemap.xml') }}
                    </label>
                    <label class="flex items-center gap-3 text-sm text-muted">
                        <input type="checkbox" class="checkbox" checked disabled>
                        {{ __('Respect robots.txt (always on)') }}
                    </label>
                    <x-primary-button>{{ __('Start crawl') }}</x-primary-button>
                </form>
            @else
                <div class="card p-6 text-sm text-muted">{{ __('Only the project owner and SEO managers can start a crawl.') }}</div>
            @endcan
        @endif

        <div class="card overflow-hidden">
            <div class="border-b border-line px-5 py-4"><h2 class="text-lg font-bold text-ink">{{ __('Crawl history') }}</h2></div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head">
                        <tr>
                            <th scope="col" class="px-5 py-3.5">{{ __('Started') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Pages') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Errors') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Duration') }}</th>
                            <th scope="col" class="px-5 py-3.5">{{ __('Started by') }}</th>
                            <th scope="col" class="px-5 py-3.5"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($crawls as $c)
                            <tr class="table-row transition hover:bg-canvas">
                                <td class="px-5 py-4 text-ink">{{ ($c->started_at ?? $c->created_at)->format('Y-m-d H:i') }}</td>
                                <td class="px-5 py-4"><x-badge :color="$c->status->color()">{{ $c->status->label() }}</x-badge></td>
                                <td class="px-5 py-4 text-ink">{{ $c->pages_crawled }}</td>
                                <td class="px-5 py-4 text-ink">{{ $c->errors_count }}</td>
                                <td class="px-5 py-4 text-muted">{{ $c->durationSeconds() !== null ? gmdate('i\m s\s', $c->durationSeconds()) : '—' }}</td>
                                <td class="px-5 py-4 text-muted">{{ $c->starter?->name ?? ($c->trigger === \App\Enums\CrawlTrigger::Scheduled ? __('Schedule') : '—') }}</td>
                                <td class="px-5 py-4 text-right"><a class="link" href="{{ route('crawls.show', [$project, $c]) }}">{{ __('View') }}</a></td>
                            </tr>
                        @empty
                            <tr class="table-row"><td colspan="7" class="px-5 py-10 text-center text-muted">{{ __('No crawls yet. Start your first crawl to see how search engines read your site.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $crawls->links() }}
    </div>
</x-app-layout>
