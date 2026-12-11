<x-admin-layout :back="$back">
    <x-slot name="header"><x-page-header :title="$project->name" :subtitle="$project->domain" icon="folder"><a href="{{ route('admin.audit', ['project' => $project->id]) }}" class="btn-primary">{{ __('Audit log of this project') }}</a></x-page-header></x-slot>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <p class="text-sm text-muted">{{ __('Read-only summary. Pages, keywords, recommendations, actions and integrations are private to project members. This view was recorded in the audit log.') }}</p>
        @include('admin.partials.project-summary')
    </div>
</x-admin-layout>
