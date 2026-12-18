<x-guest-layout :title="__('Set your password')" :subtitle="__('First-time setup of the platform administrator account')">
    <form method="POST" action="{{ route('admin.setup.store', $token) }}" class="space-y-4">
        @csrf
        <div>
            <x-input-label for="password" :value="__('New password')" />
            <x-password-input id="password" class="mt-1.5 block w-full" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
            <p class="mt-1 text-xs text-muted">{{ __('At least 10 characters with upper and lower case letters and a number.') }}</p>
        </div>
        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm password')" />
            <x-password-input id="password_confirmation" class="mt-1.5 block w-full" name="password_confirmation" required autocomplete="new-password" />
        </div>
        <x-primary-button class="w-full justify-center">{{ __('Set password') }}</x-primary-button>
    </form>
</x-guest-layout>
