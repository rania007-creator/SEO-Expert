<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.head')
    </head>
    <body class="font-sans">
        <div class="flex min-h-screen flex-col">
            <header class="flex items-center justify-between px-6 py-4 lg:px-10">
                <a href="/" class="flex items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                    <x-application-logo class="h-9 w-9 text-action" />
                    <span class="text-xl font-bold tracking-wide text-ink">{{ config('app.name') }}</span>
                </a>
                <nav class="flex items-center gap-3">
                    <x-theme-toggle />
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn-primary">{{ __('Dashboard') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="btn-secondary">{{ __('Log in') }}</a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="btn-primary">{{ __('Register') }}</a>
                        @endif
                    @endauth
                </nav>
            </header>

            <main class="flex flex-1 items-center justify-center px-6 py-16">
                <div class="max-w-2xl text-center">
                    <h1 class="text-4xl font-bold tracking-tight text-ink sm:text-5xl">{{ __('AI-powered SEO analysis and action') }}</h1>
                    <p class="mt-5 text-lg text-muted">{{ __('Rules find the facts, AI explains them, you decide, and nothing changes on your website without your approval.') }}</p>
                    <ul class="mx-auto mt-10 grid max-w-xl gap-4 text-left sm:grid-cols-3">
                        @foreach ([['search', 'Crawl and audit websites'], ['chart', 'Get AI recommendations'], ['check', 'Approve and track SEO actions']] as [$icon, $text])
                            <li class="card flex flex-col items-start gap-3 p-4 text-sm font-semibold text-ink">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-action text-white"><x-icon :name="$icon" /></span>
                                {{ __($text) }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            </main>
        </div>
    </body>
</html>
