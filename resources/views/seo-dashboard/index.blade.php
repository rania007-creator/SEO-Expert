{{--
    Module 12 — SEO Dashboard (guide M12.2, M12.3, M12.9). Served by SeoDashboardController with `$sd`: the stored summary of DashboardService
    (refreshed in the background after a crawl, a Google sync, a snapshot or a completed change) plus urls and can_manage.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('SEO Dashboard')" :subtitle="$project->name.' · '.$sd['project']['domain']" icon="home" />
    </x-slot>

    @include('seo-dashboard.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="seoDashboard(@js($sd))" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Toolbar: date range, compare, refresh, export, report shortcut --}}
        <div class="card flex flex-wrap items-end justify-between gap-4 p-4" x-show="isData" x-cloak>
            <div class="flex flex-wrap items-end gap-4">
                <div><label for="d-range" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Date range') }}</label>
                    <select id="d-range" class="input" x-model="range" :disabled="!hasSearch"><option value="7">{{ __('Last 7 days') }}</option><option value="28">{{ __('Last 28 days') }}</option><option value="90">{{ __('Last 90 days') }}</option><option value="custom">{{ __('Custom range') }}</option></select></div>
                <template x-if="range === 'custom'">
                    <div class="flex flex-wrap items-end gap-2">
                        <div><label for="d-from" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('From') }}</label><input id="d-from" type="date" class="input" x-model="custom.from" :max="data.today"></div>
                        <div><label for="d-to" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('To') }}</label><input id="d-to" type="date" class="input" x-model="custom.to" :max="data.today"></div>
                        <button type="button" class="btn-secondary" @click="loadCustom()" :disabled="!custom.from || !custom.to">{{ __('Apply') }}</button>
                    </div>
                </template>
                <label class="flex items-center gap-2 pb-2 text-sm text-ink" x-show="range !== 'custom'"><input type="checkbox" class="checkbox" x-model="compare">{{ __('Show the previous period in the chart') }}</label>
                <p class="pb-2 text-xs text-muted"><span x-text="rangeText"></span><span x-show="data.meta.data_through"> · {{ __('data up to') }} <span x-text="fmtDate(data.meta.data_through)"></span></span> · {{ __('updated') }} <span x-text="when(data.meta.generated_at)"></span></p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-secondary" :disabled="refreshing" @click="refresh()"><x-icon name="reset" class="h-5 w-5" /><span x-text="refreshing ? @js(__('Refreshing…')) : @js(__('Refresh'))"></span></button>
                <a class="btn-secondary" :href="exportUrl" x-show="hasSearch && (range !== 'custom' || (custom.from && custom.to))"><x-icon name="upload" class="h-5 w-5" />{{ __('Export CSV') }}</a>
                <a href="{{ route('reports.index', $project) }}" class="btn-primary" x-show="canGenerate"><x-icon name="document" class="h-5 w-5" />{{ __('Create a report') }}</a>
            </div>
        </div>

        @include('seo-dashboard.partials._cards')

        {{-- Confirmation toast --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[70] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
