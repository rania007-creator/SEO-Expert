<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Crawl & Audit')" :subtitle="__('Choose a project to see its crawls')" icon="search" /></x-slot>

    <div class="mx-auto max-w-3xl px-4 py-6 sm:px-6 lg:px-8">
        @if ($projects->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-action text-white"><x-icon name="search" class="h-7 w-7" /></span>
                <h2 class="mt-5 text-lg font-bold text-ink">{{ __('You are not a member of any project yet') }}</h2>
                <p class="mt-2 max-w-md text-sm text-muted">{{ __('Crawls belong to a project. Create a project, or ask a project owner to invite you, to see crawls here.') }}</p>
                @can('create', \App\Models\Project::class)
                    <a href="{{ route('projects.create') }}" class="btn-primary mt-6"><x-icon name="plus" class="h-5 w-5" />{{ __('Add Project') }}</a>
                @endcan
            </div>
        @else
            <div class="card p-6">
                <h2 class="text-lg font-bold text-ink">{{ __('Choose a project') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Pick the project whose crawls you want to open.') }}</p>
                <ul class="mt-4 divide-y divide-line">
                    @foreach ($projects as $project)
                        <li>
                            <a href="{{ route('crawls.index', $project) }}" class="flex items-center justify-between gap-3 py-3 hover:text-action">
                                <span class="flex min-w-0 items-center gap-3 font-semibold text-ink"><x-icon name="globe" class="h-5 w-5 shrink-0 text-action" /><span class="break-all">{{ $project->name }} <span class="font-normal text-muted">{{ $project->domain }}</span></span></span>
                                <x-icon name="arrow-right" class="h-4 w-4 shrink-0 text-muted" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-app-layout>
