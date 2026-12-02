<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('Projects') }}</h1>
            @can('create', \App\Models\Project::class)
                <a href="{{ route('projects.create') }}" class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700">{{ __('New project') }}</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <form method="GET" class="flex gap-2" role="search">
                <label for="q" class="sr-only">{{ __('Search projects') }}</label>
                <input id="q" name="q" value="{{ $search }}" placeholder="{{ __('Search by name or domain') }}" class="w-full sm:w-80 border-gray-300 rounded-md shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <x-secondary-button type="submit">{{ __('Search') }}</x-secondary-button>
            </form>

            @if ($projects->isEmpty())
                <div class="bg-white shadow-sm sm:rounded-lg p-8 text-center text-gray-600">
                    @if ($search !== '')
                        {{ __('No projects match your search.') }}
                    @else
                        <p class="font-medium text-gray-800">{{ __('You do not have any projects yet.') }}</p>
                        <p class="mt-1 text-sm">{{ __('A project is one website. Create one to start analysing it.') }}</p>
                        <a href="{{ route('projects.create') }}" class="mt-4 inline-block text-indigo-600 hover:underline">{{ __('Create your first project') }}</a>
                    @endif
                </div>
            @else
                <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr><th class="px-4 py-3">{{ __('Project') }}</th><th class="px-4 py-3">{{ __('Website') }}</th><th class="px-4 py-3">{{ __('Your role') }}</th><th class="px-4 py-3">{{ __('Verified') }}</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($projects as $project)
                                <tr>
                                    <td class="px-4 py-3 font-medium"><a class="text-indigo-700 hover:underline" href="{{ route('projects.show', $project) }}">{{ $project->name }}</a></td>
                                    <td class="px-4 py-3 text-gray-600">{{ $project->domain }}</td>
                                    <td class="px-4 py-3"><x-role-badge :role="$project->memberships->first()->role" /></td>
                                    <td class="px-4 py-3">{{ $project->isVerified() ? __('Yes') : __('Not yet') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $projects->links() }}
            @endif
        </div>
    </div>
</x-app-layout>
