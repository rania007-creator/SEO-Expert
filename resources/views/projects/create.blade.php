<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('New project')" :subtitle="__('Add the website you want to analyse')" icon="plus" /></x-slot>
    <div class="mx-auto max-w-2xl px-4 py-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('projects.store') }}" class="card space-y-6 p-6 sm:p-8">
            @csrf
            @include('projects._form', ['project' => null])
            <div class="flex items-center gap-3">
                <x-primary-button>{{ __('Create project') }}</x-primary-button>
                <a href="{{ route('projects.index') }}" class="btn-secondary">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
