<x-guest-layout>
    <div class="text-center" role="alert">
        <p class="text-6xl font-bold text-action">500</p>
        <h1 class="mt-2 text-xl font-bold text-ink">{{ __('Server error') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ __('Something went wrong on our side. Please try again later.') }}</p>
        <a href="{{ url('/') }}" class="btn-primary mt-6">{{ __('Back to home') }}</a>
    </div>
</x-guest-layout>
