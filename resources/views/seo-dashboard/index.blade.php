{{--
    Module 12 — SEO Dashboard: STATIC FRONTEND.
    Served by SeoDashboardPreviewController (read-only, no queries). Every number below is sample data from mock.php: no crawl, Search Console or
    Analytics data is read and nothing is aggregated. The buttons only change this browser tab. Wiring later: pass `$sd` (same shape, see
    docs/MODULE12_FRONTEND.md) from the real DashboardService and delete the `$sd ??=` line, the preview panel and the <x-google.not-wired> tags.
--}}
@php($sd ??= require resource_path('views/seo-dashboard/mock.php'))
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('SEO Dashboard')" :subtitle="$project->name.' · '.$sd['project']['domain']" icon="home" />
    </x-slot>

    @include('seo-dashboard.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="seoDashboard(@js($sd))" @keydown.escape.window="unwired = null" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Static-preview notice and demo controls. Remove when the backend is connected. --}}
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Static preview: sample data, not your real numbers')" :subtitle="__('This page shows how the Module 12 dashboard will look. Every figure is a made-up example: nothing was crawled, synced or calculated, and nothing is saved.')">
            <div class="grid gap-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end">
                <div><label for="demo-state" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input" x-model="demo.state">
                        <option value="data">{{ __('Data available') }}</option>
                        <option value="empty">{{ __('New project (no data yet)') }}</option>
                        <option value="loading">{{ __('Loading') }}</option>
                        <option value="error">{{ __('Error loading data') }}</option>
                    </select></div>
                <div><label for="demo-role" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview role') }}</label>
                    <select id="demo-role" class="input" x-model="demo.role">
                        <option value="owner">{{ __('Owner') }}</option><option value="manager">{{ __('SEO manager') }}</option><option value="editor">{{ __('Editor') }}</option><option value="viewer">{{ __('Viewer') }}</option>
                    </select></div>
            </div>
        </x-crawls.panel>

        {{-- Toolbar: date range, compare, refresh, export, report shortcut --}}
        <div class="card flex flex-wrap items-end justify-between gap-4 p-4" x-show="isData" x-cloak>
            <div class="flex flex-wrap items-end gap-4">
                <div><label for="d-range" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Date range') }}</label>
                    <select id="d-range" class="input" x-model.number="range"><option value="7">{{ __('Last 7 days') }}</option><option value="28">{{ __('Last 28 days') }}</option><option value="90">{{ __('Last 90 days') }}</option></select></div>
                <label class="flex items-center gap-2 pb-2 text-sm text-ink"><input type="checkbox" class="checkbox" x-model="compare">{{ __('Compare with the previous period') }}</label>
                <p class="pb-2 text-xs text-muted"><span x-text="rangeText"></span> · {{ __('data up to') }} <span x-text="fmtDate(data.meta.data_through)"></span> · {{ __('updated') }} <span x-text="when(data.meta.generated_at)"></span></p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-secondary" :disabled="refreshing" @click="refresh()"><x-icon name="reset" class="h-5 w-5" /><span x-text="refreshing ? @js(__('Refreshing…')) : @js(__('Refresh'))"></span></button>
                <button type="button" class="btn-secondary" @click="notWired(@js(__('Export CSV')), @js(__('The file would contain the daily search metrics of the selected range.')))"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</button><x-google.not-wired :what="__('CSV export needs the backend')" />
                <a href="{{ route('reports.index', $project) }}" class="btn-primary" x-show="canGenerate"><x-icon name="document" class="h-5 w-5" />{{ __('Create a report') }}</a>
            </div>
        </div>

        @include('seo-dashboard.partials._cards')

        {{-- Confirmation toast --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[70] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>

        {{-- Needs the backend --}}
        <div x-show="unwired" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="unwired-title">
            <div class="absolute inset-0 bg-scrim" @click="unwired = null"></div>
            <div class="card relative w-full max-w-md space-y-3 p-6">
                <div class="flex items-center gap-2"><x-google.not-wired /><h2 id="unwired-title" class="text-base font-semibold text-ink"><span x-text="unwired?.action"></span>: {{ __('not available yet') }}</h2></div>
                <p class="text-sm text-muted">{{ __('This button needs a backend that has not been built. Nothing was changed.') }}</p>
                <p class="text-sm text-muted" x-show="unwired?.detail" x-text="unwired?.detail"></p>
                <div class="flex justify-end"><button type="button" class="btn-primary" @click="unwired = null">{{ __('Understood') }}</button></div>
            </div>
        </div>
    </div>
</x-app-layout>
