<x-app-layout>
    <x-slot name="header"><x-page-header :title="__('Dashboard')" icon="home" /></x-slot>

    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="card p-6 text-ink">{{ __("You're logged in!") }}</div>
    </div>
</x-app-layout>
