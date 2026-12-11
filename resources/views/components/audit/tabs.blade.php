{{-- Sub navigation of "Crawl & Audit": crawls, audit overview, issues, settings. Keeps the selected crawl. --}}
@props(['project', 'crawl' => null])
@php
    $query = $crawl ? ['crawl' => $crawl->id] : [];
    $tabs = [
        ['label' => __('Crawls'), 'href' => route('crawls.index', $project), 'active' => request()->routeIs('crawls.*'), 'icon' => 'search'],
        ['label' => __('Audit Overview'), 'href' => route('audit.overview', [$project] + $query), 'active' => request()->routeIs('audit.overview'), 'icon' => 'shield-check'],
        ['label' => __('Issues'), 'href' => route('audit.issues', [$project] + $query), 'active' => request()->routeIs('audit.issues', 'audit.rule'), 'icon' => 'exclamation'],
        ['label' => __('On-Page'), 'href' => route('onpage.index', [$project] + $query), 'active' => request()->routeIs('onpage.*'), 'icon' => 'document'],
    ];
    if (auth()->user()->can('manage', $project)) {
        $tabs[] = ['label' => __('Audit Settings'), 'href' => route('audit.settings', $project), 'active' => request()->routeIs('audit.settings'), 'icon' => 'cog'];
    }
@endphp
<nav class="flex flex-wrap gap-2" aria-label="{{ __('Crawl and audit sections') }}">
    @foreach ($tabs as $tab)
        <a href="{{ $tab['href'] }}" @if ($tab['active']) aria-current="page" @endif
           class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action {{ $tab['active'] ? 'border-action bg-action text-white' : 'border-line bg-surface text-muted hover:bg-canvas hover:text-ink' }}">
            <x-icon :name="$tab['icon']" class="h-4 w-4" />{{ $tab['label'] }}
        </a>
    @endforeach
</nav>
