{{-- Sidebar: items are added by each module; visibility is cosmetic, policies enforce access. --}}
<div x-show="sidebar" x-cloak class="fixed inset-0 z-30 bg-scrim lg:hidden" @click="sidebar = false"></div>
<aside class="fixed inset-y-0 left-0 z-40 flex w-64 transform flex-col overflow-hidden bg-sidebar text-on-dark transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
       :class="sidebar ? 'translate-x-0' : '-translate-x-full'" aria-label="{{ __('Main navigation') }}">
    <div class="flex h-16 shrink-0 items-center justify-between px-5">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
            <x-application-logo class="h-8 w-8 text-action" />
            <span class="text-lg font-bold tracking-wide">{{ config('app.name') }}</span>
        </a>
        <button type="button" class="rounded-lg p-1.5 text-on-dark-muted hover:text-on-dark lg:hidden" @click="sidebar = false" aria-label="{{ __('Close menu') }}"><x-icon name="x" /></button>
    </div>
    <nav class="relative z-10 space-y-1 px-3 pt-4 text-sm font-medium">
        @php
            $items = [
                ['label' => 'Dashboard', 'icon' => 'home', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['label' => 'Projects', 'icon' => 'folder', 'route' => 'projects.index', 'active' => 'projects.*', 'except' => 'projects.team*'],
            ];
            // Always listed (like Team): the link opens the crawls of the project being worked on, the only project, or a project picker.
            // Access is still enforced per project by the policies and middleware on every crawl route.
            $items[] = ['label' => 'Crawl & Audit', 'icon' => 'search', 'route' => 'crawls.overview', 'active' => ['crawls.*', 'audit.*']];
            // Module 5 (Google Data): opens the current (or only) project's Google page; without one, the entry page (access empty state or project picker).
            // A Super Admin is never a project member and keeps going to the project list, as before.
            $googleProjects = \App\Models\Project::query()->visibleTo(auth()->user())->get(['projects.id']);
            $googleTarget = $googleProjects->firstWhere('id', session(\App\Http\Middleware\SetCurrentProject::SESSION_KEY)) ?? ($googleProjects->count() === 1 ? $googleProjects->first() : null);
            $items[] = $googleTarget
                ? ['label' => 'Google Data', 'icon' => 'chart', 'route' => 'google.index', 'params' => ['project' => $googleTarget->id], 'active' => 'google.*']
                : ['label' => 'Google Data', 'icon' => 'chart', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'google.overview', 'active' => 'google.*'];
            // Module 6 (Keywords, static preview): same target rules as Google Data.
            $items[] = $googleTarget
                ? ['label' => 'Keywords', 'icon' => 'search', 'route' => 'keywords.index', 'params' => ['project' => $googleTarget->id], 'active' => 'keywords.*']
                : ['label' => 'Keywords', 'icon' => 'search', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'keywords.overview', 'active' => 'keywords.*'];
            // Module 7 (Competitors & Gaps, static preview): same target rules as Google Data.
            $items[] = $googleTarget
                ? ['label' => 'Competitors & Gaps', 'icon' => 'users', 'route' => 'competitors.index', 'params' => ['project' => $googleTarget->id], 'active' => 'competitors.*']
                : ['label' => 'Competitors & Gaps', 'icon' => 'users', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'competitors.overview', 'active' => 'competitors.*'];
            if (auth()->user()->is_super_admin) {
                // Module A1: platform administration (Super Admin only; EnsureSuperAdmin enforces access).
                $items[] = ['label' => 'Administration', 'icon' => 'shield-check', 'route' => 'admin.home', 'active' => 'admin.home'];
                $items[] = ['label' => 'Platform users', 'icon' => 'users', 'route' => 'admin.users', 'active' => 'admin.users*'];
                $items[] = ['label' => 'System settings', 'icon' => 'cog', 'route' => 'admin.settings', 'active' => 'admin.settings*'];
                $items[] = ['label' => 'Subscriptions', 'icon' => 'table', 'route' => 'admin.subscriptions', 'active' => 'admin.subscriptions*'];
                $items[] = ['label' => 'All projects', 'icon' => 'folder', 'route' => 'admin.projects', 'active' => 'admin.projects*'];
                $items[] = ['label' => 'Platform audit', 'icon' => 'document', 'route' => 'admin.audit', 'active' => 'admin.audit*'];
                $items[] = ['label' => 'Problems', 'icon' => 'exclamation', 'route' => 'admin.problems', 'active' => 'admin.problems*'];
                $items[] = ['label' => 'Platform alerts', 'icon' => 'mail', 'route' => 'admin.alerts', 'active' => 'admin.alerts*'];
            }
            // Team is always listed; the page itself explains what to do when the user owns no project.
            $items[] = ['label' => 'Team', 'icon' => 'users', 'route' => 'team.index', 'active' => ['team.*', 'projects.team*']];
        @endphp
        @foreach ($items as $item)
            @php($active = request()->routeIs($item['active']) && ! request()->routeIs($item['except'] ?? []))
            <a href="{{ route($item['route'], $item['params'] ?? []) }}"
               @if ($active) aria-current="page" @endif
               class="flex items-center gap-3 rounded-xl px-3.5 py-3 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action {{ $active ? 'bg-action text-white' : 'text-on-dark-muted hover:bg-white/10 hover:text-on-dark' }}">
                <x-icon :name="$item['icon']" class="h-5 w-5" />
                {{ __($item['label']) }}
            </a>
        @endforeach
    </nav>
    {{-- Decorative growth chart, as in the design reference. --}}
    <svg class="pointer-events-none absolute bottom-0 left-0 w-full opacity-70" viewBox="0 0 256 150" fill="none" aria-hidden="true">
        <rect x="40" y="108" width="22" height="42" rx="3" fill="var(--color-action)" fill-opacity=".35"/>
        <rect x="72" y="88" width="22" height="62" rx="3" fill="var(--color-action)" fill-opacity=".5"/>
        <rect x="104" y="70" width="22" height="80" rx="3" fill="var(--color-action)" fill-opacity=".7"/>
        <rect x="136" y="48" width="22" height="102" rx="3" fill="var(--color-action)"/>
        <path d="M30 92c34-8 68-30 112-62" stroke="var(--color-action)" stroke-width="3" stroke-linecap="round"/>
        <path d="M130 30h14v14" stroke="var(--color-action)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
</aside>
