<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Website verification required')" :subtitle="$project->domain" icon="shield-check" /></x-slot>
    <div class="mx-auto max-w-2xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="card space-y-3 p-6 text-sm text-ink" role="alert">
            @can('administer', $project)
                <p>{{ __('This feature is only available for verified websites, so that we only crawl and change sites you own.') }}</p>
                <p>{{ __('Verify :domain first, then come back.', ['domain' => $project->domain]) }}</p>
            @else
                {{-- Verification belongs to the project and is done once by its owner; other members are not asked to verify anything. --}}
                <p>{{ __('This website has not been verified yet. Verification is done once for the whole project by the project owner, so you do not need to verify anything yourself.') }}</p>
                <p>{{ __('Please ask the project owner to verify :domain. This feature will open for you as soon as they have.', ['domain' => $project->domain]) }}</p>
            @endcan
            <a class="btn-primary mt-2" href="{{ route('projects.show', $project) }}"><x-icon name="arrow-left" class="h-5 w-5" />{{ __('Back to the project') }}</a>
        </div>
    </div>
</x-app-layout>
