<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold leading-tight text-gray-800">{{ $project->name }} — {{ __('Settings') }}</h1></x-slot>
    <div class="py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <form method="POST" action="{{ route('projects.update', $project) }}" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-6">
                @csrf @method('PATCH')
                @include('projects._form')
                <p class="text-xs text-amber-700">{{ __('Changing the website domain removes the verification; you will need to verify the new domain.') }}</p>
                <x-primary-button>{{ __('Save settings') }}</x-primary-button>
            </form>

            <form method="POST" action="{{ route('projects.destroy', $project) }}" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4 border border-red-200">
                @csrf @method('DELETE')
                <h2 class="text-lg font-medium text-red-700">{{ __('Delete project') }}</h2>
                <p class="text-sm text-gray-600">{{ __('This permanently deletes the project and all of its data. Type the project name to confirm.') }}</p>
                <div>
                    <x-input-label for="confirm_name" :value="__('Project name')" />
                    <x-text-input id="confirm_name" name="confirm_name" class="mt-1 block w-full" autocomplete="off" required />
                    <x-input-error class="mt-2" :messages="$errors->get('confirm_name')" />
                </div>
                <x-danger-button>{{ __('Delete project') }}</x-danger-button>
            </form>
        </div>
    </div>
</x-app-layout>
