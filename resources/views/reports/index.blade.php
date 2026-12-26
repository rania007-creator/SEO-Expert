{{--
    Module 12 — Report Generation (guide M12.4–M12.7, M12.9). Served by ReportsController with `$rp` (history, schedules, branding, members,
    section catalogue, limits and urls). PDFs are built by GenerateReportJob on the reports queue and downloaded through an authorised controller.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Reports')" :subtitle="$project->name.' · '.$rp['project']['domain']" icon="document" />
    </x-slot>

    @include('reports.partials._script')

    <div x-data="reportsPage(@js($rp))" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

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
