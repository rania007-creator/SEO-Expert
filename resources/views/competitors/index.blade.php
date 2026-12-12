{{--
    Module 7 — Competitor and Content Gap Analysis: STATIC FRONTEND.
    Served by CompetitorsPreviewController (read-only, no queries). Every number below is sample data from mock.php.
    Wiring later: pass `$cp` (same shape, see docs/MODULE7_FRONTEND.md) and delete the `$cp ??=` line, the preview panel and the
    <x-google.not-wired> tags.
--}}
@php($cp ??= require resource_path('views/competitors/mock.php'))
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Competitors & Gaps')" :subtitle="$project->name.' · '.$cp['project']['domain']" icon="users" />
    </x-slot>

    @include('competitors.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="competitorsModule(@js($cp))" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Static-preview notice and demo controls. Remove when the backend is connected. --}}
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Static preview: sample data, not connected to the backend')" :subtitle="__('This page shows how Module 7 will look. Competitors, rankings and gaps are made-up examples; nothing was crawled or analysed. Changes you make here live in this browser tab only.')">
            <div class="grid gap-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end">
                <div><label for="demo-state" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input" x-model="demo.state" @change="kPage = 1; cPage = 1">
                        <option value="data">{{ __('Competitors crawled') }}</option>
                        <option value="empty">{{ __('No competitors added yet') }}</option>
                    </select></div>
                <div><label for="demo-role" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview role') }}</label>
                    <select id="demo-role" class="input" x-model="demo.role">
                        <option value="owner">{{ __('Owner') }}</option><option value="manager">{{ __('SEO manager') }}</option><option value="editor">{{ __('Editor (read-only here)') }}</option><option value="viewer">{{ __('Viewer (read-only)') }}</option>
                    </select></div>
                <label class="flex items-center gap-2 text-sm text-ink lg:pb-2.5"><input type="checkbox" class="checkbox" x-model="demo.provider">{{ __('Keyword-data provider connected') }}</label>
            </div>
        </x-crawls.panel>

        {{-- Section tabs (same look as the Keywords, Google and Crawl tabs). --}}
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('Competitor sections') }}" role="tablist">
            @foreach ([['overview', __('Overview'), 'chart'], ['competitors', __('Competitors'), 'users'], ['keywords', __('Keyword gaps'), 'search'], ['content', __('Content gaps'), 'document'], ['clusters', __('Topic clusters'), 'folder']] as [$key, $label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="tab === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">
                    <x-icon name="{{ $icon }}" class="h-4 w-4" />{{ $label }}
                    @if ($key === 'competitors')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="visComps.length"></span>@endif
                    @if ($key === 'keywords')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="openCount(kgAll)"></span>@endif
                    @if ($key === 'content')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="openCount(cgAll)"></span>@endif
                </button>
            @endforeach
        </nav>

        {{-- Empty state: no competitor yet. Shown on every tab except Competitors (where the add button lives). --}}
        <template x-if="visComps.length === 0 && tab !== 'competitors'">
            <x-crawls.panel tone="info" icon="users" :title="__('No competitors added yet')" :subtitle="__('Add up to :n competitor websites to compare keywords and find topics they cover that you do not. Gaps appear after the first competitor crawl.', ['n' => $cp['meta']['plan_limit']])">
                <div class="flex flex-wrap gap-2"><button type="button" class="btn-primary" x-show="canManage" @click="tab = 'competitors'; openAdd()"><x-icon name="plus" class="h-5 w-5" />{{ __('Add a competitor') }}</button>
                    <button type="button" class="btn-secondary" @click="tab = 'competitors'">{{ __('Go to Competitors') }}</button></div>
                <p class="mt-3 text-sm text-muted" x-show="!canManage">{{ __('Only owners and SEO managers can add competitors.') }}</p>
            </x-crawls.panel>
        </template>

        <div x-show="tab === 'overview' && visComps.length > 0" x-cloak x-transition.opacity>@include('competitors.partials._overview')</div>
        <div x-show="tab === 'competitors'" x-cloak x-transition.opacity>@include('competitors.partials._competitors')</div>
        <div x-show="tab === 'keywords' && visComps.length > 0" x-cloak x-transition.opacity>@include('competitors.partials._keyword-gaps')</div>
        <div x-show="tab === 'content' && visComps.length > 0" x-cloak x-transition.opacity>@include('competitors.partials._content-gaps')</div>
        <div x-show="tab === 'clusters' && visComps.length > 0" x-cloak x-transition.opacity>@include('competitors.partials._clusters')</div>

        @include('competitors.partials._dialogs')

        {{-- Confirmation toast for browser-only changes. --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[60] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
