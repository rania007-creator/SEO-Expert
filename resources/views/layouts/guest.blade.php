<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.head')
    </head>
    <body class="font-sans">
        <div class="h-dvh p-2 lg:px-[5vw] lg:py-[5dvh]">
        <div class="h-full overflow-hidden rounded-2xl border border-line shadow-card lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:rounded-3xl">
            {{-- Brand panel (desktop only) --}}
            <aside class="relative hidden h-full flex-col justify-between overflow-hidden bg-sidebar p-10 text-on-dark lg:flex xl:p-14">
                <svg class="pointer-events-none absolute -bottom-24 -right-24 h-80 w-80 text-action opacity-20" viewBox="0 0 200 200" fill="currentColor" aria-hidden="true"><circle cx="100" cy="100" r="100"/></svg>
                <svg class="pointer-events-none absolute -left-16 top-1/3 h-56 w-56 text-action opacity-10" viewBox="0 0 200 200" fill="currentColor" aria-hidden="true"><circle cx="100" cy="100" r="100"/></svg>

                <div class="relative">
                    <a href="/" class="inline-flex items-center gap-4 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-action">
                        <x-application-logo class="h-12 w-12 text-action" />
                        <span class="text-3xl font-bold tracking-wide">{{ config('app.name') }}</span>
                    </a>
                    <p class="mt-3 text-lg text-on-dark-muted">{{ __('AI-powered SEO analysis and action') }}</p>
                </div>

                <div class="relative mx-auto flex min-h-0 w-full max-w-sm flex-1 items-center justify-center py-4" aria-hidden="true">
                    <svg viewBox="0 0 400 280" fill="none" class="h-auto max-h-full w-full">
                        <rect x="40" y="40" width="300" height="190" rx="14" fill="var(--color-surface)" stroke="var(--color-border)" stroke-width="3"/>
                        <circle cx="62" cy="62" r="5" fill="var(--color-action)"/><circle cx="78" cy="62" r="5" fill="var(--color-border)"/><rect x="94" y="58" width="44" height="8" rx="4" fill="var(--color-border)"/>
                        <path d="M62 170 100 140l36 22 46-40 34 18 44-44" stroke="var(--color-action)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                        <g fill="var(--color-action)"><circle cx="100" cy="140" r="5"/><circle cx="136" cy="162" r="5"/><circle cx="182" cy="122" r="5"/><circle cx="262" cy="96" r="5"/></g>
                        <rect x="224" y="150" width="20" height="50" rx="3" fill="var(--color-action)"/><rect x="252" y="130" width="20" height="70" rx="3" fill="var(--color-action)"/><rect x="280" y="110" width="20" height="90" rx="3" fill="var(--color-action)"/>
                        <rect x="62" y="196" width="90" height="7" rx="3.5" fill="var(--color-border)"/>
                        <rect x="20" y="236" width="340" height="10" rx="5" fill="var(--color-border)"/>
                        <rect x="290" y="14" width="76" height="62" rx="12" fill="var(--color-surface)" stroke="var(--color-border)" stroke-width="3"/>
                        <path d="m306 54 14-14 10 8 16-16" stroke="var(--color-action)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                        <circle cx="300" cy="176" r="38" fill="var(--color-bg)" fill-opacity=".35" stroke="var(--color-action)" stroke-width="10"/>
                        <path d="m328 204 36 36" stroke="var(--color-action)" stroke-width="12" stroke-linecap="round"/>
                    </svg>
                </div>

                <ul class="relative space-y-4 text-base">
                    @foreach ([['search', 'Crawl and audit websites'], ['chart', 'Get AI recommendations'], ['check', 'Approve and track SEO actions']] as [$icon, $text])
                        <li class="flex items-center gap-4">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-action text-white"><x-icon :name="$icon" class="h-5 w-5" /></span>
                            {{ __($text) }}
                        </li>
                    @endforeach
                </ul>
            </aside>

            {{-- Form panel --}}
            <div class="relative flex h-full flex-col items-center justify-center overflow-y-auto bg-canvas px-4 py-4 sm:px-8">
                <x-theme-toggle class="absolute right-4 top-4 sm:right-6 sm:top-6" />

                <a href="/" class="mb-4 flex items-center gap-3 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-action lg:hidden">
                    <x-application-logo class="h-10 w-10 text-action" />
                    <span class="text-2xl font-bold tracking-wide text-ink">{{ config('app.name') }}</span>
                </a>

                <div class="card auth-card w-full max-w-lg p-5 sm:p-8">
                    @if ($attributes->get('title'))
                        <div class="mb-5 text-center">
                            <x-application-logo class="mx-auto hidden h-10 w-10 text-action lg:block [@media(max-height:700px)]:!hidden" />
                            <h1 class="mt-2 text-2xl font-bold tracking-tight text-ink">{{ $attributes->get('title') }}</h1>
                            @if ($attributes->get('subtitle'))<p class="mt-1 text-sm text-muted">{{ $attributes->get('subtitle') }}</p>@endif
                        </div>
                    @endif
                    {{ $slot }}
                </div>

                @if ($attributes->get('title'))
                    <p class="auth-footer mt-4 flex items-center gap-2 text-sm text-muted"><x-icon name="shield-check" class="h-4 w-4" />{{ __('Protected by role-based access control') }}</p>
                @endif
            </div>
        </div>
        </div>
    </body>
</html>
