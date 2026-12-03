<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Project invitation')" icon="mail" /></x-slot>
    <div class="mx-auto max-w-xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="card space-y-4 p-6 text-sm text-ink">
            @if (! $invitation)
                <p role="alert">{{ __('This invitation link is invalid, expired or already used.') }}</p>
                <a class="link" href="{{ route('projects.index') }}">{{ __('Go to my projects') }}</a>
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
</x-app-layout>
