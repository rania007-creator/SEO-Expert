<x-guest-layout>
    <div class="text-center" role="alert">
        <p class="text-6xl font-bold text-action">403</p>
        <h1 class="mt-2 text-xl font-bold text-ink">{{ __('Forbidden') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ __('You do not have permission to view this page.') }}</p>
        <a href="{{ url('/') }}" class="btn-primary mt-6">{{ __('Back to home') }}</a>
    </div>
</x-guest-layout>
