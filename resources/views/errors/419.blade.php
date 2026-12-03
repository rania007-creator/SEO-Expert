<x-guest-layout>
    <div class="text-center" role="alert">
        <p class="text-6xl font-bold text-action">419</p>
        <h1 class="mt-2 text-xl font-bold text-ink">{{ __('Page expired') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ __('Your session expired. Please go back, refresh and try again.') }}</p>
        <a href="{{ url('/') }}" class="btn-primary mt-6">{{ __('Back to home') }}</a>
    </div>
</x-guest-layout>
