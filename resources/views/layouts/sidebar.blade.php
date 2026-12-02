{{-- Sidebar: items are added by each module; visibility is cosmetic, policies enforce access. --}}
<div x-show="sidebar" x-cloak class="fixed inset-0 z-30 bg-gray-900/50 lg:hidden" @click="sidebar = false"></div>
<aside class="fixed inset-y-0 left-0 z-40 w-64 bg-gray-900 text-gray-100 transform transition-transform lg:static lg:translate-x-0"
       :class="sidebar ? 'translate-x-0' : '-translate-x-full'" aria-label="{{ __('Main navigation') }}">
    <div class="h-16 flex items-center px-6 border-b border-gray-800">
        <a href="{{ route('dashboard') }}" class="text-lg font-semibold tracking-tight">{{ config('app.name') }}</a>
    </div>
    <nav class="p-3 space-y-1 text-sm">
        @php
            $items = [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard'],
                ['label' => 'Projects', 'route' => 'projects.index', 'active' => 'projects.*'],
            ];
            if (auth()->user()->is_super_admin) {
                $items[] = ['label' => 'Platform users', 'route' => 'admin.users', 'active' => 'admin.*'];
            }
            $currentProject = session(\App\Http\Middleware\SetCurrentProject::SESSION_KEY)
                ? \App\Models\Project::query()->visibleTo(auth()->user())->find(session(\App\Http\Middleware\SetCurrentProject::SESSION_KEY))
                : null;
            if ($currentProject && auth()->user()->can('manageMembers', $currentProject)) {
                $items[] = ['label' => 'Team', 'route' => 'projects.team', 'params' => $currentProject, 'active' => 'projects.team*'];
            }
        @endphp
        @foreach ($items as $item)
            <a href="{{ route($item['route'], $item['params'] ?? []) }}"
               @if (request()->routeIs($item['active'])) aria-current="page" @endif
               class="block px-3 py-2 rounded-md {{ request()->routeIs($item['active']) ? 'bg-gray-800 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}">
                {{ __($item['label']) }}
            </a>
        @endforeach
    </nav>
</aside>
