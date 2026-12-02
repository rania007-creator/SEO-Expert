<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('Website verification required') }}</h1></x-slot>
    <div class="py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6 text-sm text-gray-700 space-y-3" role="alert">
                <p>{{ __('This feature is only available for verified websites, so that we only crawl and change sites you own.') }}</p>
                <p>{{ __('Verify :domain first, then come back.', ['domain' => $project->domain]) }}</p>
                <a class="text-indigo-700 hover:underline" href="{{ route('projects.show', $project) }}">{{ __('Back to the project') }}</a>
            </div>
        </div>
    </div>
</x-app-layout>
