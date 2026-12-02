<x-guest-layout>
    <div class="text-center" role="alert">
        <p class="text-5xl font-semibold text-gray-400">500</p>
        <h1 class="mt-2 text-xl font-semibold text-gray-800">{{ __('Server error') }}</h1>
        <p class="mt-2 text-sm text-gray-600">{{ __('Something went wrong on our side. Please try again later.') }}</p>
        <a href="{{ url('/') }}" class="mt-4 inline-block text-sm text-indigo-600 hover:underline">{{ __('Back to home') }}</a>
    </div>
</x-guest-layout>
