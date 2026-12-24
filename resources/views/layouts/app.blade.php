<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.head')
    </head>
    <body class="font-sans">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-lg focus:bg-surface focus:p-2 focus:text-ink">{{ __('Skip to content') }}</a>
        <div x-data="appShell()" class="min-h-screen lg:flex">
            @include('layouts.sidebar')

            <div class="flex min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-line bg-canvas px-4 sm:px-6">
                    <div class="flex min-w-0 items-center gap-2">
                        <button type="button" class="rounded-lg p-2 text-ink hover:bg-surface focus:outline-none focus-visible:ring-2 focus-visible:ring-action lg:hidden" @click="sidebar = !sidebar" aria-label="{{ __('Toggle menu') }}">
                            <x-icon name="menu" class="h-6 w-6" />
                        </button>
                        <div class="min-w-0">@include('layouts.project-switcher')</div>
                    </div>
                    <div class="flex items-center gap-3">
                        @if (Auth::user()->is_super_admin)
                            @php($openPlatformAlerts = \App\Models\PlatformAlert::query()->where('status', 'open')->whereIn('type', app(\App\Services\Admin\PlatformAlertService::class)->visibleTypes(Auth::user()))->count())
                            <a href="{{ route('admin.alerts', ['status' => 'open']) }}" class="relative rounded-lg p-2 text-ink hover:bg-surface focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-label="{{ __('Platform alerts: :n open', ['n' => $openPlatformAlerts]) }}">
                                <x-icon name="bell" class="h-6 w-6" />
                                @if ($openPlatformAlerts > 0)<span class="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[10px] font-semibold text-white">{{ $openPlatformAlerts }}</span>@endif
                            </a>
                        @endif
                        @unless (Auth::user()->is_super_admin)
                            {{-- Module 11: the user's own notifications (alerts and action notices). --}}
                            @php($unreadNotes = Auth::user()->unreadNotifications()->count())
                            <a href="{{ route('notifications.index') }}" class="relative rounded-lg p-2 text-ink hover:bg-surface focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-label="{{ __('Notifications: :n unread', ['n' => $unreadNotes]) }}">
                                <x-icon name="bell" class="h-6 w-6" />
                                @if ($unreadNotes > 0)<span class="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[10px] font-semibold text-white">{{ $unreadNotes > 99 ? '99+' : $unreadNotes }}</span>@endif
                            </a>
                        @endunless
                        <x-theme-toggle />
                        <x-dropdown align="right" width="56">
                            <x-slot name="trigger">
                                <button class="flex items-center gap-2 rounded-full py-1 pl-1 pr-2 text-sm font-medium text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-action" aria-label="{{ __('Account menu') }}">
                                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-action text-sm font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
                                    <span class="hidden max-w-[10rem] truncate sm:inline">{{ Auth::user()->name }}</span>
                                    <x-icon name="chevron-down" class="h-4 w-4 text-muted" />
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                <div class="border-b border-line px-4 py-2 text-xs text-muted">{{ Auth::user()->email }}</div>
                                <x-dropdown-link :href="route('profile.edit')"><x-icon name="user" class="h-4 w-4 text-muted" />{{ __('Profile') }}</x-dropdown-link>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();"><x-icon name="logout" class="h-4 w-4 text-muted" />{{ __('Log Out') }}</x-dropdown-link>
                                </form>
                            </x-slot>
                        </x-dropdown>
                    </div>
                </header>

                <main id="main" class="flex-1">
                    <x-flash />
                    @isset($header)
                        <div class="mx-auto max-w-7xl px-4 pt-8 sm:px-6 lg:px-8">{{ $header }}</div>
                    @endisset
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
