<x-guest-layout :title="__('Confirm your password')" :subtitle="__('This is a secure area of the application.')">
    <p class="mb-5 text-sm text-muted">{{ __('This is a secure area of the application. Please confirm your password before continuing.') }}</p>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-password-input id="password" class="mt-1.5 block w-full" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <x-primary-button class="w-full py-3 text-base">{{ __('Confirm') }}</x-primary-button>
    </form>
</x-guest-layout>
