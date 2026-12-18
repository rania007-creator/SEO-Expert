{{--
    Module 12 — Report Generation: STATIC FRONTEND.
    Served by ReportsPreviewController (read-only, no queries). Every report, schedule and number below is sample data from mock.php. Generate, download,
    share, schedule, delete and save only change a copy in the browser tab: no PDF is built, no file or link is created and nothing is emailed.
    Wiring later: pass `$rp` (same shape, see docs/MODULE12_FRONTEND.md) and delete the `$rp ??=` line, the preview panel and the <x-google.not-wired> tags.
--}}
@php($rp ??= require resource_path('views/reports/mock.php'))
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Reports')" :subtitle="$project->name.' · '.$rp['project']['domain']" icon="document" />
    </x-slot>

    @include('reports.partials._script')

    <div x-data="reportsPage(@js($rp))" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Static-preview notice and demo controls. Remove when the backend is connected. --}}
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Static preview: sample data, no real report is created')" :subtitle="__('This page shows how Module 12 reports will look. The reports are made-up examples. Generating, downloading, sharing, scheduling and saving only change this browser tab: no PDF is built, no link is created and nothing is emailed.')">
            <div class="grid gap-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end">
                <div><label for="demo-state" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input" x-model="demo.state" @change="page = 1"><option value="data">{{ __('Reports available') }}</option><option value="empty">{{ __('No reports yet') }}</option></select></div>
                <div><label for="demo-role" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview role') }}</label>
                    <select id="demo-role" class="input" x-model="demo.role"><option value="owner">{{ __('Owner') }}</option><option value="manager">{{ __('SEO manager') }}</option><option value="editor">{{ __('Editor (can view and download)') }}</option><option value="viewer">{{ __('Viewer (can view and download)') }}</option></select></div>
                <label class="flex items-center gap-2 pb-2 text-sm text-ink"><input type="checkbox" class="checkbox" x-model="demo.failNext">{{ __('Make the next report fail') }}</label>
            </div>
        </x-crawls.panel>

        <nav class="flex flex-wrap gap-2" aria-label="{{ __('Report sections') }}" role="tablist">
            @foreach ([['create', __('New report'), 'plus'], ['history', __('History'), 'table'], ['schedule', __('Schedules'), 'bell'], ['branding', __('Branding'), 'pencil']] as [$key, $label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="tab === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">
                    <x-icon name="{{ $icon }}" class="h-4 w-4" />{{ $label }}
                    @if ($key === 'history')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="visItems.length"></span>@endif
                </button>
            @endforeach
        </nav>

        <div x-show="tab === 'create'" x-cloak x-transition.opacity>@include('reports.partials._create')</div>
        <div x-show="tab === 'history'" x-cloak x-transition.opacity>@include('reports.partials._history')</div>
        <div x-show="tab === 'schedule'" x-cloak x-transition.opacity>@include('reports.partials._schedule')</div>
        <div x-show="tab === 'branding'" x-cloak x-transition.opacity>@include('reports.partials._branding')</div>

        @include('reports.partials._dialogs')

        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[70] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
