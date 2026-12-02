<x-guest-layout :title="__('Welcome back')" :subtitle="__('Sign in to your SEO EXPERT account')">
    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email address')" />
            <x-text-input id="email" class="mt-1.5 block w-full" icon="mail" type="email" name="email" :value="old('email')" :placeholder="__('Enter your email address')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-password-input id="password" class="mt-1.5 block w-full" name="password" :placeholder="__('Enter your password')" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label for="remember_me" class="inline-flex items-center gap-2">
            <input id="remember_me" type="checkbox" class="checkbox" name="remember">
            <span class="text-sm text-muted">{{ __('Remember me') }}</span>
        </label>

        <x-primary-button class="w-full py-3 text-base">{{ __('Sign in') }} <x-icon name="arrow-right" class="h-5 w-5" /></x-primary-button>
    </form>

    <div class="mt-6 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm">
        @if (Route::has('register'))
            <span class="text-muted">{{ __("Don't have an account?") }} <a class="link" href="{{ route('register') }}">{{ __('Sign up') }}</a></span>
        @endif
        @if (Route::has('password.request'))
            <a class="link" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
        @endif
    </div>
</x-guest-layout>
