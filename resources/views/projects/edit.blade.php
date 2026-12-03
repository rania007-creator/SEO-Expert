<x-app-layout>
    <x-slot name="header"><x-page-header :title="$project->name.' — '.__('Settings')" :subtitle="$project->domain" icon="cog" /></x-slot>
    <div class="mx-auto max-w-2xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('projects.update', $project) }}" class="card space-y-6 p-6 sm:p-8">
            @csrf @method('PATCH')
            @include('projects._form')
            <p class="alert flex items-start gap-2 text-xs" style="--badge-color: var(--color-warning)"><x-icon name="exclamation" class="h-4 w-4 shrink-0 text-warning" />{{ __('Changing the website domain removes the verification; you will need to verify the new domain.') }}</p>
            <x-primary-button>{{ __('Save settings') }}</x-primary-button>
        </form>

        <form method="POST" action="{{ route('projects.destroy', $project) }}" class="card space-y-4 border-danger p-6 sm:p-8">
            @csrf @method('DELETE')
            <h2 class="text-lg font-bold text-danger">{{ __('Delete project') }}</h2>
            <p class="text-sm text-muted">{{ __('This permanently deletes the project and all of its data. Type the project name to confirm.') }}</p>
            <div>
                <x-input-label for="confirm_name" :value="__('Project name')" />
                <x-text-input id="confirm_name" name="confirm_name" class="mt-1.5 block w-full" autocomplete="off" required />
                <x-input-error class="mt-2" :messages="$errors->get('confirm_name')" />
            </div>
            <x-danger-button>{{ __('Delete project') }}</x-danger-button>
        </form>
    </div>
</x-app-layout>
