<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Crawl & Audit')" :subtitle="$project->domain" icon="search" /></x-slot>

    <div class="mx-auto max-w-3xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="card flex flex-col items-center px-6 py-14 text-center" role="status">
            <span class="flex h-16 w-16 items-center justify-center rounded-2xl" style="background: color-mix(in srgb, var(--color-warning) 16%, transparent); color: var(--color-warning)">
                <x-icon name="shield-check" class="h-8 w-8" />
            </span>
            @can('administer', $project)
                <h2 class="mt-5 text-lg font-bold text-ink">{{ __('Verify Your Website') }}</h2>
                <p class="mt-2 max-w-md text-sm text-muted">{{ __('Your website needs to be verified before you can start crawling and auditing. Complete website verification to unlock SEO analysis and audit features.') }}</p>
                <a class="btn-primary mt-6" href="{{ route('projects.edit', $project) }}#verification"><x-icon name="shield-check" class="h-5 w-5" />{{ __('Verify Website') }}</a>
            @else
                <h2 class="mt-5 text-lg font-bold text-ink">{{ __('Website Verification Required') }}</h2>
                <p class="mt-2 max-w-md text-sm text-muted">{{ __('This website has not been verified yet. Please contact the project owner to complete website verification before crawling and auditing can begin.') }}</p>
            @endcan
        </div>
    </div>
</x-app-layout>
