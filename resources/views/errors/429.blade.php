<x-guest-layout>
    <div class="text-center" role="alert">
        <p class="text-6xl font-bold text-action">429</p>
        <h1 class="mt-2 text-xl font-bold text-ink">{{ __('Too many requests') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ __('You are doing that too often. Please wait a moment and try again.') }}</p>
        <a href="{{ url('/') }}" class="btn-primary mt-6">{{ __('Back to home') }}</a>
    </div>
</x-guest-layout>
