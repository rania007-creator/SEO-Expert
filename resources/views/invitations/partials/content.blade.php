@if (session('error'))
    <div class="alert flex items-center gap-2" style="--badge-color: var(--color-danger)" role="alert"><x-icon name="exclamation" class="h-5 w-5 shrink-0 text-danger" />{{ session('error') }}</div>
@endif
@if (! $invitation)
    <p role="alert">{{ __('This invitation link is invalid, expired or already used.') }}</p>
    <a class="link" href="{{ $signedIn ? route('projects.index') : route('login') }}">{{ $signedIn ? __('Go to my projects') : __('Go to sign in') }}</a>
@elseif ($emailMismatch)
    <p role="alert">{{ __('This invitation was sent to a different email address. Sign in with the invited address to accept it.') }}</p>
@elseif ($needsSignIn)
    <p>{{ __('You have been invited to join :project as :role.', ['project' => $invitation->project->name, 'role' => $invitation->role->label()]) }}</p>
    <p>{{ __('An account already exists for :email. Sign in with it, then open this link again to accept the invitation.', ['email' => $invitation->email]) }}</p>
    <a class="btn-primary inline-flex" href="{{ route('login') }}">{{ __('Sign in') }}</a>
@elseif (! $signedIn)
    <p>{{ __('You have been invited to join :project as :role.', ['project' => $invitation->project->name, 'role' => $invitation->role->label()]) }}</p>
    <form method="POST" action="{{ route('invitations.accept', $token) }}" class="space-y-4">
        @csrf
        <div>
            <x-input-label for="invite_email" :value="__('Email')" />
            <x-text-input id="invite_email" class="mt-1.5 block w-full" icon="mail" type="email" :value="$invitation->email" readonly disabled />
        </div>
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-password-input id="password" class="mt-1.5 block w-full" name="password" required autofocus autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-password-input id="password_confirmation" class="mt-1.5 block w-full" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>
        <x-primary-button class="w-full py-3 text-base">{{ __('Accept invitation and create account') }} <x-icon name="arrow-right" class="h-5 w-5" /></x-primary-button>
    </form>
@else
    <p>{{ __('You have been invited to join :project as :role.', ['project' => $invitation->project->name, 'role' => $invitation->role->label()]) }}</p>
    <form method="POST" action="{{ route('invitations.accept', $token) }}">
        @csrf
        <x-primary-button>{{ __('Accept invitation') }}</x-primary-button>
    </form>
@endif
