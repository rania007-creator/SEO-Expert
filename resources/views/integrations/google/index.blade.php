{{--
    Module 5 — Google Search Console and Analytics. `$google` is built by GooglePageData (connection state, properties, sync history, role flags,
    endpoint URLs); the report figures are fetched from the read-only JSON endpoints by partials/_script.blade.php.
    Documentation: docs/MODULE5_FRONTEND.md and docs/INTEGRATIONS.md.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Google Data')" :subtitle="$google['project']['domain']" icon="chart" />
    </x-slot>

    @include('integrations.google.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="googleModule(@js($google))" @keydown.escape.window="disconnectOpen = false" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Section tabs (same look as the Crawl and Audit tabs). --}}
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('Google data sections') }}" role="tablist">
            @foreach ([['search', __('Search Console'), 'search'], ['analytics', __('Analytics'), 'chart'], ['connection', __('Connection'), 'link']] as [$key, $label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="tab === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">
                    <x-icon name="{{ $icon }}" class="h-4 w-4" />{{ $label }}
                </button>
            @endforeach
        </nav>

        <div x-show="tab === 'search'" x-cloak>@include('integrations.google.partials._search')</div>
        <div x-show="tab === 'analytics'" x-cloak>@include('integrations.google.partials._analytics')</div>
        <div x-show="tab === 'connection'" x-cloak>@include('integrations.google.partials._connection')</div>
    </div>
</x-app-layout>
