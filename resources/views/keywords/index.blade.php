{{--
    Module 6 — Keyword, Ranking and Opportunity Analysis: STATIC FRONTEND.
    Served by KeywordsPreviewController (read-only, no queries). Every number below is sample data from mock.php.
    Wiring later: pass `$kw` (same shape, see docs/MODULE6_FRONTEND.md) and delete the `$kw ??=` line, the preview panel and the
    <x-google.not-wired> tags.
--}}
@php($kw ??= require resource_path('views/keywords/mock.php'))
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Keywords')" :subtitle="$project->name.' · '.$kw['project']['domain']" icon="search" />
    </x-slot>

    @include('keywords.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="keywordsModule(@js($kw))" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Static-preview notice and demo controls. Remove when the backend is connected. --}}
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Static preview: sample data, not connected to the backend')" :subtitle="__('This page shows how Module 6 will look. Keywords, rankings and opportunities are made-up examples. Changes you make here live in this browser tab only.')">
            <div class="flex flex-wrap items-end gap-4">
                <div><label for="demo-state" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input" x-model="demo.state" @change="page = 1; oppPage = 1">
                        <option value="data">{{ __('Search data imported') }}</option>
                        <option value="no_data">{{ __('Google connected, no data yet') }}</option>
                        <option value="not_connected">{{ __('Google not connected') }}</option>
                    </select></div>
                <div><label for="demo-role" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview role') }}</label>
                    <select id="demo-role" class="input" x-model="demo.role">
                        <option value="owner">{{ __('Owner') }}</option><option value="manager">{{ __('SEO manager') }}</option><option value="editor">{{ __('Editor') }}</option><option value="viewer">{{ __('Viewer (read-only)') }}</option>
                    </select></div>
                <label class="flex items-center gap-2 pb-2.5 text-sm text-ink"><input type="checkbox" class="checkbox" x-model="demo.provider">{{ __('Keyword-data provider connected') }}</label>
            </div>
        </x-crawls.panel>

        {{-- Section tabs (same look as the Crawl, Audit and Google tabs). --}}
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('Keyword sections') }}" role="tablist">
            @foreach ([['overview', __('Overview'), 'chart'], ['keywords', __('Keywords'), 'search'], ['opportunities', __('Opportunities'), 'exclamation']] as [$key, $label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="tab === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">
                    <x-icon name="{{ $icon }}" class="h-4 w-4" />{{ $label }}
                    @if ($key === 'opportunities')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="oppCount('all')"></span>@endif
                </button>
            @endforeach
        </nav>

        {{-- Blocked / empty states, shown on every tab when there is nothing to analyse. --}}
        <template x-if="demo.state === 'not_connected' && all.length === 0">
            <x-crawls.panel tone="neutral" icon="link" :title="__('Google Search Console is not connected')" :subtitle="__('Keywords, rankings and opportunities come from your Search Console data. Connect Google first, or add keywords by hand to start a list.')">
                <div class="flex flex-wrap gap-2"><a href="{{ route('google.index', $project) }}" class="btn-primary"><x-icon name="link" class="h-5 w-5" />{{ __('Open Google Data') }}</a>
                    <button type="button" class="btn-secondary" x-show="canManage" @click="openAdd()"><x-icon name="plus" class="h-5 w-5" />{{ __('Add a keyword') }}</button></div>
            </x-crawls.panel>
        </template>
        <template x-if="demo.state === 'no_data' && all.length === 0">
            <x-crawls.panel tone="info" icon="reset" :title="__('No search data imported yet')" :subtitle="__('Keywords appear after the first Search Console import finishes (it loads the last 90 days). You can add or import keywords in the meantime.')">
                <div class="flex flex-wrap gap-2"><button type="button" class="btn-primary" x-show="canManage" @click="openAdd()"><x-icon name="plus" class="h-5 w-5" />{{ __('Add a keyword') }}</button>
                    <button type="button" class="btn-secondary" x-show="canManage" @click="importOpen = true"><x-icon name="upload" class="h-5 w-5" />{{ __('Import CSV') }}</button>
                    <a href="{{ route('google.index', $project) }}" class="btn-secondary">{{ __('See sync status') }}</a></div>
            </x-crawls.panel>
        </template>

        <div x-show="tab === 'overview'" x-cloak x-transition.opacity>@include('keywords.partials._overview')</div>
        <div x-show="tab === 'keywords'" x-cloak x-transition.opacity>@include('keywords.partials._keywords')</div>
        <div x-show="tab === 'opportunities'" x-cloak x-transition.opacity>@include('keywords.partials._opportunities')</div>

        @include('keywords.partials._dialogs')

        {{-- Confirmation toast for browser-only changes. --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[60] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
