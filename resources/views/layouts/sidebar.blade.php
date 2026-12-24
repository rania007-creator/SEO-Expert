{{-- Sidebar: items are added by each module; visibility is cosmetic, policies enforce access.
     Same look and collapse behaviour as the Super Admin sidebar (components/admin-layout). Needs the `appShell()` Alpine data from the app layout. --}}
<div x-show="sidebar" x-cloak class="fixed inset-0 z-30 bg-scrim lg:hidden" @click="sidebar = false"></div>
<aside class="fixed inset-y-0 left-0 z-40 flex w-64 transform flex-col bg-sidebar text-on-dark transition-all duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
       :class="[sidebar ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-[4.75rem]' : 'lg:w-64']" aria-label="{{ __('Main navigation') }}">
    <div class="flex h-16 shrink-0 items-center gap-2 border-b border-white/10 px-4" :class="collapsed ? 'lg:flex-col lg:h-auto lg:gap-3 lg:py-3 lg:px-0 lg:justify-center' : 'justify-between'">
        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
            <x-application-logo class="h-8 w-8 shrink-0 text-action" />
            <span class="min-w-0" :class="collapsed ? 'lg:hidden' : ''"><span class="block truncate text-base font-bold leading-tight">{{ config('app.name') }}</span><span class="block text-xs text-on-dark-muted">{{ __('Workspace') }}</span></span>
        </a>
        <button type="button" class="hidden rounded-lg p-1.5 text-on-dark-muted transition hover:bg-white/10 hover:text-on-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-action lg:block" @click="toggle()"
                :aria-label="collapsed ? @js(__('Expand sidebar')) : @js(__('Collapse sidebar'))" :aria-expanded="! collapsed">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4" width="17" height="16" rx="3"/><path d="M9 4v16"/><path :d="collapsed ? 'm13.5 9.5 2.5 2.5-2.5 2.5' : 'm15.5 9.5-2.5 2.5 2.5 2.5'"/></svg>
        </button>
        <button type="button" class="rounded-lg p-1.5 text-on-dark-muted hover:text-on-dark lg:hidden" @click="sidebar = false" aria-label="{{ __('Close menu') }}"><x-icon name="x" /></button>
    </div>

    <nav class="sidebar-scroll min-h-0 flex-1 space-y-5 overflow-y-auto overflow-x-hidden px-3 py-4 text-sm font-medium">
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
            // Module 8 (AI Recommendations and Content Assistant, static preview): same target rules as Google Data.
            $items[] = $googleTarget
                ? ['label' => 'AI Assistant', 'icon' => 'pencil', 'route' => 'recommendations.index', 'params' => ['project' => $googleTarget->id], 'active' => 'recommendations.*']
                : ['label' => 'AI Assistant', 'icon' => 'pencil', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'recommendations.overview', 'active' => 'recommendations.*'];
            // Module 9 (SEO Action Center, static preview): same target rules as Google Data.
            $items[] = $googleTarget
                ? ['label' => 'Action Center', 'icon' => 'check-circle', 'route' => 'actions.index', 'params' => ['project' => $googleTarget->id], 'active' => 'actions.*']
                : ['label' => 'Action Center', 'icon' => 'check-circle', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'actions.overview', 'active' => 'actions.*'];
            // Module 10 (Website): the website connection and the changes applied to it; same target rules as Google Data.
            $items[] = $googleTarget ? ['label' => 'Website', 'icon' => 'globe', 'route' => 'website.index', 'params' => ['project' => $googleTarget->id], 'active' => 'website.*'] : ['label' => 'Website', 'icon' => 'globe', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'website.overview', 'active' => 'website.*'];
            // Module 11 (Monitoring & Alerts): same target rules as Google Data.
            $items[] = $googleTarget
                ? ['label' => 'Monitoring & Alerts', 'icon' => 'bell', 'route' => 'monitoring.index', 'params' => ['project' => $googleTarget->id], 'active' => ['monitoring.*', 'alerts.*']]
                : ['label' => 'Monitoring & Alerts', 'icon' => 'bell', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'monitoring.overview', 'active' => ['monitoring.*', 'alerts.*']];
            // Module 12 (SEO Dashboard and Reports, static preview): same target rules as Google Data.
            $items[] = $googleTarget
                ? ['label' => 'SEO Dashboard', 'icon' => 'home', 'route' => 'seo-dashboard.index', 'params' => ['project' => $googleTarget->id], 'active' => 'seo-dashboard.*']
                : ['label' => 'SEO Dashboard', 'icon' => 'home', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'seo-dashboard.overview', 'active' => 'seo-dashboard.*'];
            $items[] = $googleTarget
                ? ['label' => 'Reports', 'icon' => 'document', 'route' => 'reports.index', 'params' => ['project' => $googleTarget->id], 'active' => 'reports.*']
                : ['label' => 'Reports', 'icon' => 'document', 'route' => auth()->user()->is_super_admin ? 'projects.index' : 'reports.overview', 'active' => 'reports.*'];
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
        {{-- Visual grouping only: every item keeps its own route, visibility rule and active rule. --}}
        @php
            $sectionOf = ['Dashboard' => 'Dashboard', 'Projects' => 'Workspace', 'Team' => 'Workspace',
                'Crawl & Audit' => 'SEO tools', 'Google Data' => 'SEO tools', 'Keywords' => 'SEO tools', 'Competitors & Gaps' => 'SEO tools', 'AI Assistant' => 'SEO tools', 'Action Center' => 'SEO tools', 'SEO Dashboard' => 'SEO tools', 'Reports' => 'SEO tools'];
            $sectionOf['Website'] = 'SEO tools';   // Module 10
            $sectionOf['Monitoring & Alerts'] = 'SEO tools';   // Module 11
            $groups = ['Dashboard' => [], 'Workspace' => [], 'SEO tools' => [], 'Administration' => []];
            foreach ($items as $item) {
                $item['is_active'] = request()->routeIs($item['active']) && ! request()->routeIs($item['except'] ?? []);
                $groups[$sectionOf[$item['label']] ?? 'Administration'][] = $item;
            }
        @endphp
        @foreach (array_filter($groups) as $heading => $group)
            <div>
                <p class="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-[0.14em] text-on-dark-muted" :class="collapsed ? 'lg:hidden' : ''">{{ __($heading) }}</p>
                <div class="space-y-1">
                    @foreach ($group as $item)
                        <a href="{{ route($item['route'], $item['params'] ?? []) }}" title="{{ __($item['label']) }}"
                           @if ($item['is_active']) aria-current="page" @endif
                           class="relative flex items-center gap-3 rounded-xl px-3 py-2.5 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action {{ $item['is_active'] ? 'bg-action text-white' : 'text-on-dark-muted hover:bg-white/10 hover:text-on-dark' }}"
                           :class="collapsed ? 'lg:justify-center lg:px-0' : ''">
                            <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />
                            <span class="min-w-0 flex-1 truncate" :class="collapsed ? 'lg:hidden' : ''">{{ __($item['label']) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>

    {{-- Profile card (read-only role lookup for the project being worked on; shows what the user already is). --}}
    @php
        $meSide = auth()->user();
        // Role in the project being worked on; without one, the user's highest role across their projects.
        $roleProject = $googleTarget ? \App\Models\Project::query()->find($googleTarget->id) : null;
        $sideRole = $roleProject?->roleFor($meSide)
            ?? $meSide->projects()->get()->map(fn ($p) => $p->pivot->role)->filter()->map(fn ($r) => $r instanceof \App\Enums\Role ? $r : \App\Enums\Role::from($r))->sortByDesc(fn ($r) => $r->level())->first();
        $roleLabel = $meSide->is_super_admin ? __('Super Admin') : ($sideRole?->label() ?? __('Member'));
        $profileRoute = $meSide->is_super_admin ? 'admin.profile' : 'profile.edit';
    @endphp
    <a href="{{ route($profileRoute) }}" title="{{ __('My profile') }}" class="m-3 flex shrink-0 items-center gap-3 rounded-xl border border-white/10 bg-white/5 p-2.5 transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :class="collapsed ? 'lg:justify-center lg:p-1.5' : ''" @if (request()->routeIs($profileRoute)) aria-current="page" @endif>
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-action text-sm font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($meSide->name, 0, 2)) }}</span>
        <span class="min-w-0 flex-1" :class="collapsed ? 'lg:hidden' : ''"><span class="block truncate text-sm font-semibold text-on-dark">{{ $meSide->name }}</span><span class="block truncate text-xs text-on-dark-muted">{{ $roleLabel }}</span></span>
        <x-icon name="arrow-right" class="h-4 w-4 shrink-0 text-on-dark-muted" ::class="collapsed ? 'lg:hidden' : ''" />
    </a>
</aside>
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('appShell', () => ({
            sidebar: false,
            // Same storage key as the Super Admin layout, so the choice follows the user between the two.
            collapsed: (() => { try { return localStorage.getItem('adminSidebar') === '1'; } catch (e) { return false; } })(),
            toggle() { this.collapsed = ! this.collapsed; try { localStorage.setItem('adminSidebar', this.collapsed ? '1' : '0'); } catch (e) {} },
        }));
    });
</script>
