<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('Project invitation') }}</h1></x-slot>
    <div class="py-8">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4 text-sm text-gray-700">
                @if (! $invitation)
                    <p role="alert">{{ __('This invitation link is invalid, expired or already used.') }}</p>
                    <a class="text-indigo-700 hover:underline" href="{{ route('projects.index') }}">{{ __('Go to my projects') }}</a>
                @elseif ($emailMismatch)
                    <p role="alert">{{ __('This invitation was sent to a different email address. Sign in with the invited address to accept it.') }}</p>
                @else
                    <p>{{ __('You have been invited to join :project as :role.', ['project' => $invitation->project->name, 'role' => $invitation->role->label()]) }}</p>
                    <form method="POST" action="{{ route('invitations.accept', $token) }}">
                        @csrf
                        <x-primary-button>{{ __('Accept invitation') }}</x-primary-button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
