{{--
    Module 9 — SEO Action Center and Approval. Served by ActionCenterController: `$ac` is built by ActionExplorer from the database (shape in
    docs/MODULE9_FRONTEND.md). Every decision is saved on the server and enforced again there (ActionWorkflow); nothing here changes a website by itself.
--}}
@php($urls = ['base' => route('actions.index', $project), 'data' => route('actions.data', $project), 'export' => route('actions.export', $project)])
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('SEO Action Center')" :subtitle="$project->name.' · '.$ac['project']['domain']" icon="check-circle" />
    </x-slot>

    @include('actions.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="actionCenter(@js($ac), @js($urls))" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Section tabs (same look as the Keywords, Competitors and AI Assistant tabs). --}}
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('Action Center sections') }}" role="tablist">
            @foreach ([['overview', __('Overview'), 'chart'], ['list', __('Actions'), 'table'], ['board', __('Board'), 'folder'], ['activity', __('Activity'), 'document'], ['settings', __('Approval rules'), 'shield-check']] as [$key, $label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="tab === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">
                    <x-icon name="{{ $icon }}" class="h-4 w-4" />{{ $label }}
                    @if ($key === 'list')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="countOf('pending_approval')" :title="@js(__('Pending approval'))"></span>@endif
                </button>
            @endforeach
        </nav>

        <div x-show="tab === 'overview'" x-cloak x-transition.opacity>@include('actions.partials._overview')</div>
        <div x-show="tab === 'list'" x-cloak x-transition.opacity>@include('actions.partials._list')</div>
        <div x-show="tab === 'board'" x-cloak x-transition.opacity>@include('actions.partials._board')</div>
        <div x-show="tab === 'activity'" x-cloak x-transition.opacity>@include('actions.partials._activity')</div>
        <div x-show="tab === 'settings'" x-cloak x-transition.opacity>@include('actions.partials._settings')</div>

        @include('actions.partials._dialogs')

        {{-- Result of the last action. --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[70] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
