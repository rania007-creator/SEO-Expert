<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Projects')" :subtitle="__('Manage and track your SEO projects')" icon="folder">
            @can('create', \App\Models\Project::class)
                <a href="{{ route('projects.create') }}" class="btn-primary"><x-icon name="plus" class="h-5 w-5" />{{ __('New project') }}</a>
            @endcan
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <div class="card p-4 sm:p-5">
            <form method="GET" class="flex flex-wrap gap-3" role="search">
                <label for="q" class="sr-only">{{ __('Search projects') }}</label>
                <x-text-input id="q" name="q" icon="search" :value="$search" :placeholder="__('Search by name or domain')" class="w-full sm:w-96" />
                <button type="submit" class="btn-primary">{{ __('Search') }}</button>
            </form>
        </div>

        @if ($projects->isEmpty())
            <div class="card p-10 text-center">
                @if ($search !== '')
                    <p class="text-muted">{{ __('No projects match your search.') }}</p>
                @else
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-action text-white"><x-icon name="folder" class="h-7 w-7" /></span>
                    <p class="mt-4 text-lg font-semibold text-ink">{{ __('You do not have any projects yet.') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('A project is one website. Create one to start analysing it.') }}</p>
                    <a href="{{ route('projects.create') }}" class="btn-primary mt-5"><x-icon name="plus" class="h-5 w-5" />{{ __('Create your first project') }}</a>
                @endif
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="table-head">
                            <tr>
                                <th scope="col" class="px-5 py-3.5">{{ __('Project') }}</th>
                                <th scope="col" class="px-5 py-3.5">{{ __('Website') }}</th>
                                <th scope="col" class="px-5 py-3.5">{{ __('Your role') }}</th>
                                <th scope="col" class="px-5 py-3.5">{{ __('Verified') }}</th>
                                <th scope="col" class="px-5 py-3.5 text-right">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($projects as $project)
                                @php($role = $project->memberships->first()->role)
                                <tr class="table-row transition hover:bg-canvas">
                                    <td class="px-5 py-4">
                                        <a class="flex items-center gap-3 font-semibold text-ink hover:text-action" href="{{ route('projects.show', $project) }}">
                                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-canvas text-action"><x-icon name="globe" class="h-5 w-5" /></span>
                                            {{ $project->name }}
                                        </a>
                                    </td>
                                    <td class="px-5 py-4 text-ink"><span class="inline-flex items-center gap-2"><x-icon name="link" class="h-4 w-4 text-action" />{{ $project->domain }}</span></td>
                                    <td class="px-5 py-4"><x-role-badge :role="$role" /></td>
                                    <td class="px-5 py-4">
                                        @if ($project->isVerified())
                                            <x-badge color="success"><x-icon name="check-circle" class="h-4 w-4" />{{ __('Yes') }}</x-badge>
                                        @else
                                            <x-badge color="neutral"><x-icon name="minus-circle" class="h-4 w-4" />{{ __('Not yet') }}</x-badge>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex items-center justify-end gap-4">
                                            <a class="link" href="{{ route('projects.show', $project) }}">{{ __('Open') }}</a>
                                            @if ($role->atLeast(\App\Enums\Role::Owner))
                                                <a class="link" href="{{ route('projects.edit', $project) }}">{{ __('Settings') }}</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $projects->links() }}
        @endif
    </div>
</x-app-layout>
