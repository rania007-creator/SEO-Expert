{{--
    Module 8 — AI Recommendation and Content Assistant. Served by RecommendationsController: `$ai` is built by AiExplorer from the database
    (shape in docs/MODULE8_FRONTEND.md). Every action is saved on the server; the AI only suggests and never changes a website.
--}}
@php($urls = ['data' => route('recommendations.data', $project), 'generate' => route('recommendations.generate', $project), 'content' => route('recommendations.content', $project), 'export' => route('recommendations.export', $project),
    'recs' => route('recommendations.index', $project), 'links' => route('recommendations.index', $project).'/links', 'intents' => route('recommendations.index', $project).'/intents', 'actions' => route('actions.index', $project)])
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('AI Recommendations & Content Assistant')" :subtitle="$project->name.' · '.$ai['project']['domain']" icon="pencil" />
    </x-slot>

    @include('recommendations.partials._script')
    @vite('resources/js/google-explorer.js')

    <div x-data="aiModule(@js($ai), @js($urls))" x-init="poll()" @keydown.escape.window="closeAll()" class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">

        {{-- Background run status: queued, running, finished or failed. --}}
        <div x-show="running" x-cloak><x-crawls.panel tone="info" icon="chart" :title="__('Generating recommendations')" :subtitle="__('This runs in the background and can take a few minutes. You can leave this page; the results are saved.')">
            <p class="text-sm text-muted" role="status" aria-live="polite" x-text="data.meta.run.message"></p></x-crawls.panel></div>
        <div x-show="!running && data.meta.run.status === 'failed'" x-cloak><x-crawls.panel tone="danger" icon="exclamation" :title="__('The last run failed')" :subtitle="__('Nothing was lost. Try again in a few minutes.')" /></div>

        {{-- Section tabs (same look as the Keywords, Competitors and Crawl tabs). --}}
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('AI assistant sections') }}" role="tablist">
            @foreach ([['overview', __('Overview'), 'chart'], ['recs', __('Recommendations'), 'check-circle'], ['assistant', __('Content assistant'), 'pencil'], ['links', __('Internal linking'), 'link'], ['intent', __('Search intent'), 'search'], ['usage', __('Usage & privacy'), 'shield-check']] as [$key, $label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'page' : null"
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action"
                        :class="tab === '{{ $key }}' ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink'">
                    <x-icon name="{{ $icon }}" class="h-4 w-4" />{{ $label }}
                    @if ($key === 'recs')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="countNew"></span>@endif
                    @if ($key === 'links')<span class="rounded-full bg-canvas px-2 text-xs text-ink" x-text="linkCount"></span>@endif
                </button>
            @endforeach
        </nav>

        {{-- AI not available / daily limit reached: shown on every tab. Rule-based advice and templates keep working. --}}
        <div x-show="aiOff" x-cloak><x-crawls.panel tone="warning" icon="exclamation" :title="__('AI is not available for this project')" :subtitle="__('Recommendations are written from fixed rules and content briefs from a template built from your own data. To use an AI provider, the platform administrator sets LLM_DRIVER, LLM_API_KEY and LLM_MODEL in the server settings.')" /></div>
        <div x-show="!aiOff && limitReached" x-cloak><x-crawls.panel tone="warning" icon="exclamation" :title="__('Daily AI limit reached')" :subtitle="__('New AI requests resume tomorrow. Rule-based advice and templates are still available.')" /></div>

        <div x-show="tab === 'overview'" x-cloak x-transition.opacity>@include('recommendations.partials._overview')</div>
        <div x-show="tab === 'recs'" x-cloak x-transition.opacity>@include('recommendations.partials._recommendations')</div>
        <div x-show="tab === 'assistant'" x-cloak x-transition.opacity>@include('recommendations.partials._assistant')</div>
        <div x-show="tab === 'links'" x-cloak x-transition.opacity>@include('recommendations.partials._links')</div>
        <div x-show="tab === 'intent'" x-cloak x-transition.opacity>@include('recommendations.partials._intent')</div>
        <div x-show="tab === 'usage'" x-cloak x-transition.opacity>@include('recommendations.partials._usage')</div>

        @include('recommendations.partials._dialogs')

        {{-- Confirmation toast. --}}
        <div x-show="toast" x-cloak x-transition class="fixed bottom-4 left-1/2 z-[60] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink shadow-card" role="status" aria-live="polite" x-text="toast"></div>
    </div>
</x-app-layout>
