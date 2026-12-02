<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ $project->name }}</h1>
                <p class="text-sm text-gray-500">{{ $project->domain }}</p>
            </div>
            <x-role-badge :role="$role" />
        </div>
    </x-slot>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h2 class="text-lg font-medium text-gray-900">{{ __('Next steps') }}</h2>
                <ol class="mt-3 list-decimal ps-5 space-y-2 text-sm text-gray-700">
                    <li class="{{ $project->isVerified() ? 'line-through text-gray-400' : '' }}">{{ __('Verify that you own the website') }}
                        <x-term :text="__('Verification proves you own the site, so we only analyse and change websites you control.')" /></li>
                    <li>{{ __('Run your first crawl to analyse the pages of the site') }}</li>
                </ol>
            </div>

            <div class="flex flex-wrap gap-4 text-sm">
                @can('manageMembers', $project)
                    <a class="text-indigo-700 hover:underline" href="{{ route('projects.team', $project) }}">{{ __('Team') }}</a>
                @endcan
                @can('administer', $project)
                    <a class="text-indigo-700 hover:underline" href="{{ route('projects.edit', $project) }}">{{ __('Settings') }}</a>
                @endcan
                <form method="POST" action="{{ route('projects.leave', $project) }}" onsubmit="return confirm(@js(__('Leave this project?')))">
                    @csrf
                    <button class="text-red-700 hover:underline">{{ __('Leave project') }}</button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
