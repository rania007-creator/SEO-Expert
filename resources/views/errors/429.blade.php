<x-guest-layout>
    <div class="text-center" role="alert">
        <p class="text-5xl font-semibold text-gray-400">429</p>
        <h1 class="mt-2 text-xl font-semibold text-gray-800">{{ __('Too many requests') }}</h1>
        <p class="mt-2 text-sm text-gray-600">{{ __('You are doing that too often. Please wait a moment and try again.') }}</p>
        <a href="{{ url('/') }}" class="mt-4 inline-block text-sm text-indigo-600 hover:underline">{{ __('Back to home') }}</a>
    </div>
</x-guest-layout>
