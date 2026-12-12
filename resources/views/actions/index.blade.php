{{--
    Module 9 — SEO Action Center and Approval: STATIC FRONTEND.
    Served by ActionCenterPreviewController (read-only, no queries). Every action, value, comment and history row below is sample data from mock.php.
    Approve, reject, schedule, edit, assign and the other buttons only change a copy in the browser tab. Wiring later: pass `$ac` (same shape, see
    docs/MODULE9_FRONTEND.md) and delete the `$ac ??=` line, the preview panel and the <x-google.not-wired> tags.
--}}
@php($ac ??= require resource_path('views/actions/mock.php'))
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('SEO Action Center')" :subtitle="$project->name.' · '.$ac['project']['domain']" icon="check-circle" />
    </x-slot>

    @include('actions.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="actionCenter(@js($ac))" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Static-preview notice and demo controls. Remove when the backend is connected. --}}
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Static preview: sample data, nothing is applied to any website')" :subtitle="__('This page shows how Module 9 will look. The actions, values and comments are made-up examples. Approving, rejecting, scheduling and the other buttons only change this browser tab: nothing is saved, no approval is recorded and no website is changed.')">
            <div class="grid gap-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end">
                <div><label for="demo-state" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input" x-model="demo.state" @change="page = 1; sel = []; detailId = null">
                        <option value="data">{{ __('Actions available') }}</option>
                        <option value="empty">{{ __('No actions yet') }}</option>
                    </select></div>
                <div><label for="demo-role" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview role') }}</label>
                    <select id="demo-role" class="input" x-model="demo.role" @change="sel = []">
                        <option value="owner">{{ __('Owner') }}</option><option value="manager">{{ __('SEO manager') }}</option><option value="editor">{{ __('Editor (can edit and assign, cannot approve)') }}</option><option value="viewer">{{ __('Viewer (read-only)') }}</option>
                    </select></div>
            </div>
        </x-crawls.panel>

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

        {{-- Confirmation toast for browser-only changes. --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[70] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
