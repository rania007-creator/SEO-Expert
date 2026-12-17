{{--
    Module 6 — Keyword, Ranking and Opportunity Analysis. Served by KeywordsController; `$kw` comes from KeywordExplorer::page().
    Keywords, overview, opportunities and keyword detail are loaded from the JSON endpoints in `$kw['urls']` (see partials/_script).
--}}
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Keywords')" :subtitle="$project->name.' · '.$kw['project']['domain']" icon="search">
            {{-- Shown on the Keywords tab only; the keyword module (below) answers the event with the current filters. --}}
            <div class="relative" x-data="{ on: false, open: false }" @kw-tab.window="on = $event.detail === 'keywords'" x-show="on" x-cloak @click.outside="open = false" @keydown.escape.window="open = false">
                <button type="button" class="btn-secondary" @click="open = ! open" :aria-expanded="open" aria-haspopup="menu">
                    <x-icon name="upload" class="h-5 w-5" />{{ __('Export') }}<x-icon name="chevron-down" class="h-4 w-4 text-muted" />
                </button>
                <div x-show="open" x-cloak x-transition.opacity.duration.100ms role="menu" @click="open = false" style="display: none;"
                     class="absolute end-0 z-50 mt-2 w-48 rounded-xl border border-line bg-surface py-1 shadow-lg">
                    <x-crawls.menu-item as="button" type="button" icon="table" @click="$dispatch('kw-export', 'csv')">{{ __('Export CSV') }}</x-crawls.menu-item>
                    <x-crawls.menu-item as="button" type="button" icon="document" @click="$dispatch('kw-export', 'pdf')">{{ __('Export PDF') }}</x-crawls.menu-item>
                </div>
            </div>
        </x-page-header>
    </x-slot>

    @include('keywords.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="keywordsModule(@js($kw))" @keydown.escape.window="closeAll()" @kw-export.window="exportFile($event.detail)" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        <p class="rounded-xl border border-danger px-4 py-2 text-sm text-danger" x-show="loadError" x-cloak role="alert" x-text="loadError"></p>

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
        <template x-if="kwTotal === 0 && emptyState === 'not_connected'">
            <x-crawls.panel tone="neutral" icon="link" :title="__('Google Search Console is not connected')" :subtitle="__('Keywords, rankings and opportunities come from your Search Console data. Connect Google first, or add keywords by hand to start a list.')">
                <div class="flex flex-wrap gap-2"><a href="{{ route('google.index', $project) }}" class="btn-primary"><x-icon name="link" class="h-5 w-5" />{{ __('Open Google Data') }}</a>
                    <button type="button" class="btn-secondary" x-show="canManage" @click="openAdd()"><x-icon name="plus" class="h-5 w-5" />{{ __('Add a keyword') }}</button></div>
            </x-crawls.panel>
        </template>
        <template x-if="kwTotal === 0 && emptyState === 'no_data'">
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

        {{-- Confirmation / error toast. --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[60] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
