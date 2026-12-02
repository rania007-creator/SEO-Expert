<x-guest-layout :title="__('Forgot your password?')" :subtitle="__('We will email you a link to choose a new one.')">
    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1.5 block w-full" icon="mail" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-primary-button class="w-full py-3 text-base">{{ __('Email Password Reset Link') }}</x-primary-button>
    </form>

    <p class="mt-6 text-center text-sm"><a class="link" href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
</x-guest-layout>
