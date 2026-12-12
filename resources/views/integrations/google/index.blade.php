{{--
    Module 5 — Google Search Console and Analytics: STATIC FRONTEND.
    No route, controller or backend exists for this page yet, so nothing links here and every number below is sample data from mock.php.
    Wiring later: add the routes/controller, pass `$google` (same shape, see docs/MODULE5_FRONTEND.md) and delete the `$google ??=` line,
    the preview panel and the <x-google.not-wired> tags.
--}}
@php($google ??= require resource_path('views/integrations/google/mock.php'))
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Google Data')" :subtitle="$google['project']['domain']" icon="chart" />
    </x-slot>

    @include('integrations.google.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="googleModule(@js($google))" @keydown.escape.window="unwired = null; disconnectOpen = false" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Static-preview notice and demo controls. Remove when the backend is connected. --}}
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Static preview: sample data, not connected to the backend')" :subtitle="__('This page shows how Module 5 will look. Nothing is imported from Google, and buttons marked Not wired do nothing yet.')">
            <div class="flex flex-wrap items-end gap-4">
                <div><label for="demo-state" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input" x-model="demo.state" @change="tab = connected ? 'search' : 'connection'">
                        <option value="not_connected">{{ __('Not connected') }}</option>
                        <option value="needs_property">{{ __('Connected, property not chosen') }}</option>
                        <option value="no_data">{{ __('Connected, no data yet') }}</option>
                        <option value="syncing">{{ __('Connected, sync running') }}</option>
                        <option value="connected">{{ __('Connected, data imported') }}</option>
                        <option value="revoked">{{ __('Access revoked by Google') }}</option>
                    </select></div>
                <div><label for="demo-role" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview role') }}</label>
                    <select id="demo-role" class="input" x-model="demo.role">
                        <option value="owner">{{ __('Owner') }}</option><option value="manager">{{ __('SEO manager') }}</option><option value="editor">{{ __('Editor / viewer') }}</option>
                    </select></div>
                <label class="flex items-center gap-2 pb-2.5 text-sm text-ink"><input type="checkbox" class="checkbox" x-model="demo.ga">{{ __('Analytics property configured') }}</label>
            </div>
        </x-crawls.panel>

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

        {{-- "Needs the backend" dialog: shown instead of pretending that an action worked. --}}
        <div x-show="unwired" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="unwired-title">
            <div class="absolute inset-0 bg-scrim" @click="unwired = null"></div>
            <div class="card relative w-full max-w-md space-y-3 p-6" @click.outside="unwired = null">
                <div class="flex items-center gap-3"><span class="tint-icon flex h-11 w-11 items-center justify-center rounded-xl" style="--tone: var(--color-warning)"><x-icon name="exclamation" class="h-5 w-5" /></span>
                    <h2 id="unwired-title" class="text-base font-semibold text-ink"><span x-text="unwired?.action"></span>: {{ __('not available yet') }}</h2></div>
                <p class="text-sm text-muted">{{ __('This action needs the Module 5 backend (routes, OAuth, jobs), which has not been built. Nothing was sent to Google and nothing was changed or saved.') }}</p>
                <p class="text-sm text-muted" x-show="unwired?.detail" x-text="unwired?.detail"></p>
                <div class="flex justify-end"><button type="button" class="btn-primary" @click="unwired = null">{{ __('Understood') }}</button></div>
            </div>
        </div>
    </div>
</x-app-layout>
