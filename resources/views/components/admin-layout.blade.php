{{-- Layout of the Super Admin area: grouped, collapsible sidebar, notifications, profile. Normal accounts keep layouts/app. --}}
@props(['back' => null])
@php
    $me = Auth::user();
    $pending = \App\Models\User::query()->where('approval_status', 'pending')->count();
    $unread = $me->unreadNotifications()->count();
    $notes = $me->notifications()->limit(6)->get()->map(fn ($n) => [
        'id' => $n->id, 'title' => $n->data['title'] ?? __('Notification'), 'message' => $n->data['message'] ?? '', 'url' => $n->data['url'] ?? null,
        'at' => $n->created_at->format('d-M-Y, g:i a'), 'read' => $n->read_at !== null,
    ])->values();
    $groups = [
        'Dashboard' => [['Overview', 'home', 'admin.home', 'admin.home']],
        'Operations' => [
            ['Platform users', 'users', 'admin.users', 'admin.users*', $pending],
            ['All projects', 'folder', 'admin.projects', 'admin.projects*'],
            ['Platform audit', 'document', 'admin.audit', 'admin.audit*'],
            ['Platform problems', 'exclamation', 'admin.problems', 'admin.problems*'],
        ],
        'Administration' => [
            ['Subscriptions', 'table', 'admin.subscriptions', 'admin.subscriptions*'],
            ['System settings', 'cog', 'admin.settings', 'admin.settings*'],
            ['Platform alerts', 'bell', 'admin.alerts', 'admin.alerts'],
            ['Alert settings', 'mail', 'admin.alert-settings', 'admin.alert-settings'],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>@include('layouts.head')</head>
    <body class="font-sans">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-lg focus:bg-surface focus:p-2 focus:text-ink">{{ __('Skip to content') }}</a>
        <div x-data="adminShell()" class="min-h-screen lg:flex">
            <div x-show="sidebar" x-cloak class="fixed inset-0 z-30 bg-scrim lg:hidden" @click="sidebar = false"></div>
            <aside class="fixed inset-y-0 left-0 z-40 flex w-64 transform flex-col bg-sidebar text-on-dark transition-all duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
                   :class="[sidebar ? 'translate-x-0' : '-translate-x-full', collapsed ? 'lg:w-[4.75rem]' : 'lg:w-64']" aria-label="{{ __('Administration navigation') }}">
                <div class="flex h-16 shrink-0 items-center gap-2 border-b border-white/10 px-4" :class="collapsed ? 'lg:flex-col lg:h-auto lg:gap-3 lg:py-3 lg:px-0 lg:justify-center' : 'justify-between'">
                    <a href="{{ route('admin.home') }}" class="flex min-w-0 items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                        <x-application-logo class="h-8 w-8 shrink-0 text-action" />
                        <span class="min-w-0" :class="collapsed ? 'lg:hidden' : ''"><span class="block truncate text-base font-bold leading-tight">{{ config('app.name') }}</span><span class="block text-xs text-on-dark-muted">{{ __('Administration') }}</span></span>
                    </a>
                    <button type="button" class="hidden rounded-lg p-1.5 text-on-dark-muted transition hover:bg-white/10 hover:text-on-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-action lg:block" @click="toggle()"
                            :aria-label="collapsed ? @js(__('Expand sidebar')) : @js(__('Collapse sidebar'))" :aria-expanded="! collapsed">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4" width="17" height="16" rx="3"/><path d="M9 4v16"/><path :d="collapsed ? 'm13.5 9.5 2.5 2.5-2.5 2.5' : 'm15.5 9.5-2.5 2.5 2.5 2.5'"/></svg>
                    </button>
                    <button type="button" class="rounded-lg p-1.5 text-on-dark-muted hover:text-on-dark lg:hidden" @click="sidebar = false" aria-label="{{ __('Close menu') }}"><x-icon name="x" /></button>
                </div>

                <nav class="sidebar-scroll min-h-0 flex-1 space-y-5 overflow-y-auto overflow-x-hidden px-3 py-4 text-sm font-medium">
                    @foreach ($groups as $heading => $items)
                        <div>
                            <p class="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-[0.14em] text-on-dark-muted" :class="collapsed ? 'lg:hidden' : ''">{{ __($heading) }}</p>
                            <div class="space-y-1">
                                @foreach ($items as $item)
                                    @php($active = request()->routeIs($item[3]))
                                    <a href="{{ route($item[2]) }}" title="{{ __($item[0]) }}" @if ($active) aria-current="page" @endif
                                       class="relative flex items-center gap-3 rounded-xl px-3 py-2.5 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-action {{ $active ? 'bg-action text-white' : 'text-on-dark-muted hover:bg-white/10 hover:text-on-dark' }}"
                                       :class="collapsed ? 'lg:justify-center lg:px-0' : ''">
                                        <x-icon :name="$item[1]" class="h-5 w-5 shrink-0" />
                                        <span class="min-w-0 flex-1 truncate" :class="collapsed ? 'lg:hidden' : ''">{{ __($item[0]) }}</span>
                                        @if (($item[4] ?? 0) > 0)
                                            <span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-danger px-1.5 text-[11px] font-semibold text-white" :class="collapsed ? 'lg:absolute lg:right-1.5 lg:top-0.5 lg:h-4 lg:min-w-4 lg:px-1 lg:text-[10px]' : ''" aria-label="{{ __(':n pending', ['n' => $item[4]]) }}">{{ $item[4] }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </nav>

                <a href="{{ route('admin.profile') }}" title="{{ __('My profile') }}" class="m-3 flex shrink-0 items-center gap-3 rounded-xl border border-white/10 bg-white/5 p-2.5 transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-action" :class="collapsed ? 'lg:justify-center lg:p-1.5' : ''" @if (request()->routeIs('admin.profile')) aria-current="page" @endif>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-action text-sm font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($me->name, 0, 2)) }}</span>
                    <span class="min-w-0 flex-1" :class="collapsed ? 'lg:hidden' : ''"><span class="block truncate text-sm font-semibold text-on-dark">{{ $me->name }}</span><span class="block text-xs text-on-dark-muted">{{ __('Super Admin') }}</span></span>
                    <x-icon name="arrow-right" class="h-4 w-4 shrink-0 text-on-dark-muted" ::class="collapsed ? 'lg:hidden' : ''" />
                </a>
            </aside>

            <div class="flex min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-line bg-canvas px-4 sm:px-6">
                    <div class="flex min-w-0 items-center gap-2">
                        <button type="button" class="rounded-lg p-2 text-ink hover:bg-surface focus:outline-none focus-visible:ring-2 focus-visible:ring-action lg:hidden" @click="sidebar = ! sidebar" aria-label="{{ __('Toggle menu') }}"><x-icon name="menu" class="h-6 w-6" /></button>
                        @if ($back)
                            <a href="{{ $back }}" aria-label="{{ __('Back') }}" title="{{ __('Back') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-line bg-surface text-ink transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action"><x-icon name="arrow-left" class="h-5 w-5" /></a>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        <x-theme-toggle />
                        {{-- Notifications --}}
                        <div class="relative" x-data="adminNotifications(@js($notes), {{ $unread }}, @js(route('admin.notifications.read-all')), @js(url('/admin/notifications')))" @click.outside="open = false" @keydown.escape.window="open = false">
                            <button type="button" @click="open = ! open" :aria-expanded="open" aria-haspopup="true" class="relative flex h-10 w-10 items-center justify-center rounded-full border border-line bg-surface text-ink transition hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-label="{{ __('Notifications') }}">
                                <x-icon name="bell" class="h-5 w-5" />
                                <span x-show="unread > 0" x-cloak x-text="unread > 9 ? '9+' : unread" class="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-danger px-1 text-[11px] font-semibold text-white"></span>
                            </button>
                            <div x-show="open" x-cloak x-transition style="display: none;" class="fixed inset-x-3 top-[4.25rem] z-50 max-h-[80vh] overflow-hidden rounded-2xl border border-line bg-surface shadow-xl sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-[26rem]">
                                <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
                                    <div><h2 class="text-base font-semibold text-ink">{{ __('My notifications') }}</h2><p class="text-xs text-muted">{{ __('Registrations, platform alerts and system updates.') }}</p></div>
                                    <button type="button" @click="markAll()" x-show="unread > 0" class="shrink-0 text-sm font-semibold text-action hover:underline">{{ __('Mark all as read') }}</button>
                                </div>
                                <ul class="max-h-[55vh] space-y-3 overflow-y-auto p-4">
                                    <template x-for="n in items" :key="n.id">
                                        <li class="rounded-xl border p-3.5 transition" :class="n.read ? 'border-line bg-surface' : 'border-action/40 bg-action/5'">
                                            <div class="flex items-start justify-between gap-3">
                                                <button type="button" class="min-w-0 flex-1 text-left" @click="view(n)">
                                                    <span class="block truncate text-sm font-semibold text-ink" x-text="n.title"></span>
                                                    <span class="mt-0.5 line-clamp-2 block text-xs text-muted" x-text="n.message"></span>
                                                    <span class="mt-1.5 block text-xs text-muted" x-text="n.at"></span>
                                                </button>
                                                <span x-show="! n.read" class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-action" aria-label="{{ __('Unread') }}"></span>
                                            </div>
                                            <div class="mt-2 flex justify-end gap-4 text-xs font-semibold text-action">
                                                <button type="button" @click="view(n)" class="hover:underline">{{ __('Open') }}</button>
                                                <button type="button" x-show="! n.read" @click="markRead(n)" class="hover:underline">{{ __('Mark read') }}</button>
                                            </div>
                                        </li>
                                    </template>
                                    <li x-show="items.length === 0" class="py-8 text-center text-sm text-muted">{{ __('No notifications yet.') }}</li>
                                </ul>
                                <div class="border-t border-line p-4"><a href="{{ route('admin.notifications') }}" class="btn-primary w-full justify-center">{{ __('Show all my notifications') }}</a></div>
                            </div>
                            {{-- Detail of one notification --}}
                            <template x-teleport="body">
                                <div x-show="detail" x-cloak style="display: none;" class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="note-title" @keydown.escape.window="detail = null">
                                    <div class="absolute inset-0 bg-scrim" @click="detail = null"></div>
                                    <div class="card relative w-full max-w-lg shadow-xl" x-show="detail" x-transition>
                                        <div class="flex items-start justify-between gap-4 border-b border-line px-6 py-4"><div><h2 id="note-title" class="text-lg font-semibold text-ink" x-text="detail?.title"></h2><p class="text-xs text-muted" x-text="detail?.at"></p></div>
                                            <button type="button" @click="detail = null" class="rounded-lg p-1.5 text-muted hover:bg-canvas hover:text-ink" aria-label="{{ __('Close') }}"><x-icon name="x" class="h-5 w-5" /></button></div>
                                        <p class="px-6 py-5 text-sm text-ink" x-text="detail?.message"></p>
                                        <div class="flex justify-end gap-2 border-t border-line bg-canvas px-6 py-4">
                                            <button type="button" class="btn-secondary" @click="detail = null">{{ __('Close') }}</button>
                                            <a x-show="detail?.url" :href="detail?.url" class="btn-primary">{{ __('Review') }}</a>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                        <x-dropdown align="right" width="56">
                            <x-slot name="trigger">
                                <button class="flex items-center gap-2 rounded-full border border-line bg-surface py-1 pl-1 pr-2 text-sm font-medium text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-label="{{ __('Account menu') }}">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-action text-xs font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($me->name, 0, 2)) }}</span>
                                    <x-icon name="chevron-down" class="h-4 w-4 text-muted" />
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                <div class="border-b border-line px-4 py-2 text-xs text-muted">{{ $me->email }}</div>
                                <x-dropdown-link :href="route('admin.profile')"><x-icon name="user" class="h-4 w-4 text-muted" />{{ __('My profile') }}</x-dropdown-link>
                                <form method="POST" action="{{ route('logout') }}">@csrf
                                    <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();"><x-icon name="logout" class="h-4 w-4 text-muted" />{{ __('Log Out') }}</x-dropdown-link>
                                </form>
                            </x-slot>
                        </x-dropdown>
                    </div>
                </header>

                <main id="main" class="flex-1">
                    <x-flash />
                    @isset($header)<div class="mx-auto max-w-7xl px-4 pt-8 sm:px-6 lg:px-8">{{ $header }}</div>@endisset
                    {{ $slot }}
                </main>
            </div>

            {{-- One confirmation dialog for every status-changing action (replaces the browser confirm box). --}}
            <div x-data x-show="$store.adminUi.c.open" x-cloak style="display: none;" class="fixed inset-0 z-[80] flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-text" @keydown.escape.window="$store.adminUi.c.open = false">
                <div class="absolute inset-0 bg-scrim" @click="$store.adminUi.c.open = false"></div>
                <form method="POST" :action="$store.adminUi.c.action" class="card relative w-full max-w-md shadow-xl" x-show="$store.adminUi.c.open" x-transition>
                    @csrf
                    <input type="hidden" name="_method" :value="$store.adminUi.c.method">
                    <input type="hidden" name="confirmed" value="1">
                    <div class="px-6 pb-2 pt-6">
                        <h2 id="confirm-title" class="text-lg font-semibold text-ink" x-text="$store.adminUi.c.title"></h2>
                        <p id="confirm-text" class="mt-2 text-sm text-muted" x-text="$store.adminUi.c.message"></p>
                    </div>
                    <div class="flex justify-end gap-2 px-6 pb-6 pt-4">
                        <button type="button" class="btn-secondary" @click="$store.adminUi.c.open = false">{{ __('Cancel') }}</button>
                        <button type="submit" :class="$store.adminUi.c.danger ? 'btn-danger' : 'btn-primary'" x-text="$store.adminUi.c.label"></button>
                    </div>
                </form>
            </div>
        </div>
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.store('adminUi', {
                    c: { open: false, title: '', message: '', label: '', danger: false, action: '', method: 'POST' },
                    confirm(o) { this.c = Object.assign({ open: true, danger: false, method: 'POST', label: 'Confirm' }, o); },
                });
                Alpine.data('adminShell', () => ({
                    sidebar: false,
                    collapsed: (() => { try { return localStorage.getItem('adminSidebar') === '1'; } catch (e) { return false; } })(),
                    toggle() { this.collapsed = ! this.collapsed; try { localStorage.setItem('adminSidebar', this.collapsed ? '1' : '0'); } catch (e) {} },
                }));
                Alpine.data('remoteContent', (name) => ({
                    name, html: '', loading: false, error: false,
                    async load(url) {
                        this.html = ''; this.error = false; this.loading = true;
                        window.dispatchEvent(new CustomEvent('open-modal', { detail: name }));
                        try {
                            const r = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                            if (! r.ok) throw new Error(r.status);
                            this.html = await r.text();
                        } catch (e) { this.error = true; }
                        this.loading = false;
                    },
                }));
                Alpine.data('adminNotifications', (items, unread, readAllUrl, base) => ({
                    items, unread, open: false, detail: null,
                    async post(url) {
                        const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                        return r.ok ? r.json() : null;
                    },
                    async markRead(n) { const j = await this.post(base + '/' + n.id + '/read'); if (j) { n.read = true; this.unread = j.unread; } },
                    async markAll() { const j = await this.post(readAllUrl); if (j) { this.items.forEach(n => n.read = true); this.unread = j.unread; } },
                    view(n) { this.detail = n; this.open = false; if (! n.read) this.markRead(n); },
                }));
            });
            // After a filter reload, put the cursor back where the administrator was typing.
            document.addEventListener('DOMContentLoaded', () => {
                try {
                    const id = sessionStorage.getItem('adminFocus'); sessionStorage.removeItem('adminFocus');
                    const el = id ? document.getElementById(id) : null;
                    if (el && el.type === 'text' || el && el.type === 'search') { el.focus(); const l = el.value.length; el.setSelectionRange(l, l); }
                } catch (e) {}
            });
        </script>
    </body>
</html>
