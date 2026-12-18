{{--
    Module 8 — AI Recommendation and Content Assistant: STATIC FRONTEND.
    Served by RecommendationsPreviewController (read-only, no queries, no AI call). Every recommendation, brief, link and intent below is
    sample data from mock.php. Wiring later: pass `$ai` (same shape, see docs/MODULE8_FRONTEND.md) and delete the `$ai ??=` line, the
    preview panel and the <x-google.not-wired> tags.
--}}
@php($ai ??= require resource_path('views/recommendations/mock.php'))
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('AI Recommendations & Content Assistant')" :subtitle="$project->name.' · '.$ai['project']['domain']" icon="pencil" />
    </x-slot>

    @include('recommendations.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="aiModule(@js($ai))" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Static-preview notice and demo controls. Remove when the backend is connected. --}}
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Static preview: sample data, no AI was called')" :subtitle="__('This page shows how Module 8 will look. Recommendations, briefs, link ideas and intent labels are made-up examples; no AI provider was contacted and nothing was analysed. Changes you make here live in this browser tab only.')">
            <div class="grid gap-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end">
                <div><label for="demo-state" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview state') }}</label>
                    <select id="demo-state" class="input" x-model="demo.state" @change="rPage = 1">
                        <option value="data">{{ __('Recommendations generated') }}</option>
                        <option value="empty">{{ __('Nothing generated yet') }}</option>
                        <option value="disabled">{{ __('AI switched off') }}</option>
                    </select></div>
                <div><label for="demo-role" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Preview role') }}</label>
                    <select id="demo-role" class="input" x-model="demo.role">
                        <option value="owner">{{ __('Owner') }}</option><option value="manager">{{ __('SEO manager') }}</option><option value="editor">{{ __('Editor') }}</option><option value="viewer">{{ __('Viewer (read-only)') }}</option>
                    </select></div>
                <label class="flex items-center gap-2 text-sm text-ink lg:pb-2.5"><input type="checkbox" class="checkbox" x-model="demo.limit">{{ __('Monthly AI limit reached') }}</label>
            </div>
        </x-crawls.panel>

        {{-- Section tabs (same look as the Keywords, Competitors and Crawl tabs). --}}
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('AI assistant sections') }}" role="tablist">
            @foreach ([['overview', __('Overview'), 'chart'], ['recs', __('Recommendations'), 'check-circle'], ['assistant', __('Content assistant'), 'pencil'], ['links', __('Internal linking'), 'link'], ['intent', __('Search intent'), 'search'], ['usage', __('Usage & privacy'), 'shield-check']] as [$key, $label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="tab === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">
                    <x-icon name="{{ $icon }}" class="h-4 w-4" />{{ $label }}
                    @if ($key === 'recs')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="countNew"></span>@endif
                    @if ($key === 'links')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="empty ? 0 : linkCount"></span>@endif
                </button>
            @endforeach
        </nav>

        {{-- AI switched off / limit reached: shown on every tab. --}}
        <div x-show="aiOff" x-cloak><x-crawls.panel tone="danger" icon="exclamation" :title="__('AI is switched off for this project')" :subtitle="__('Existing recommendations stay visible. Generating new ones, briefs and intent labels is paused. Rule-based template advice still works.')" /></div>
        <div x-show="!aiOff && limitReached" x-cloak><x-crawls.panel tone="warning" icon="exclamation" :title="__('Monthly AI limit reached')" :subtitle="__('New AI requests resume on :d. Template-based recommendations are still available.', ['d' => \Illuminate\Support\Carbon::parse($ai['meta']['resets'])->format('M j, Y')])" /></div>

        <div x-show="tab === 'overview'" x-cloak x-transition.opacity>@include('recommendations.partials._overview')</div>
        <div x-show="tab === 'recs'" x-cloak x-transition.opacity>@include('recommendations.partials._recommendations')</div>
        <div x-show="tab === 'assistant'" x-cloak x-transition.opacity>@include('recommendations.partials._assistant')</div>
        <div x-show="tab === 'links'" x-cloak x-transition.opacity>@include('recommendations.partials._links')</div>
        <div x-show="tab === 'intent'" x-cloak x-transition.opacity>@include('recommendations.partials._intent')</div>
        <div x-show="tab === 'usage'" x-cloak x-transition.opacity>@include('recommendations.partials._usage')</div>

        @include('recommendations.partials._dialogs')

        {{-- Confirmation toast for browser-only changes. --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[60] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
