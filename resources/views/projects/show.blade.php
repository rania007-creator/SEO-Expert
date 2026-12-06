<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$project->name" :subtitle="$project->domain" icon="globe">
            <x-role-badge :role="$role" />
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-info-card :label="__('Website')" icon="globe" tone="info" :hint="__('Domain of this project')"><span class="break-all">{{ $project->domain }}</span></x-info-card>
            <x-info-card :label="__('Verification')" icon="shield-check" :tone="$project->isVerified() ? 'success' : 'warning'" :hint="$project->isVerified() ? __('Ownership confirmed') : __('Ownership not confirmed yet')">
                @if ($project->isVerified())
                    <x-badge color="success"><x-icon name="check-circle" class="h-4 w-4" />{{ __('Verified') }}</x-badge>
                @else
                    <x-badge color="warning"><x-icon name="exclamation" class="h-4 w-4" />{{ __('Pending') }}</x-badge>
                @endif
            </x-info-card>
            <x-info-card :label="__('Business type')" icon="folder" tone="neutral" :hint="__('Kind of website')">{{ $project->business_type?->label() }}</x-info-card>
            <x-info-card :label="__('Your role')" icon="user" :hint="__('Your access in this project')" :tone="in_array($role, [\App\Enums\Role::Owner, \App\Enums\Role::SeoManager], true) ? 'info' : 'neutral'"><x-role-badge :role="$role" /></x-info-card>
        </dl>

        @php
            // Steps depend on each other: a step is done, active (the next thing to do) or pending (waiting for an earlier step).
            $verified = $project->isVerified();
            $hasCrawl = $project->crawls()->where('status', 'completed')->exists();
            $canVerify = auth()->user()->can('administer', $project);
            $steps = [
                ['key' => 'verify', 'label' => __('Verify that you own the website'), 'hint' => __('Verification proves you own the site, so we only analyse and change websites you control.'),
                 'state' => $verified ? 'done' : 'active', 'href' => (! $verified && $canVerify) ? route('projects.edit', $project).'#verification' : null],
                ['key' => 'crawl', 'label' => __('Run your first crawl to analyse the pages of the site'), 'hint' => null,
                 'state' => $hasCrawl ? 'done' : ($verified ? 'active' : 'pending'), 'href' => ($verified && ! $hasCrawl) ? route('crawls.index', $project) : null],
            ];
            $stepTone = ['done' => 'success', 'active' => 'warning', 'pending' => 'neutral'];
            $stepText = ['done' => __('Completed'), 'active' => __('Up next'), 'pending' => __('Waiting for the previous step')];
        @endphp
        <section class="card p-5 sm:p-6">
            <h2 class="text-base font-semibold text-ink">{{ __('Next steps') }}</h2>
            <p class="mt-0.5 text-sm text-muted">{{ __('Complete these steps in order to start analysing your website.') }}</p>
            <ol class="mt-4 space-y-3 text-sm">
                @foreach ($steps as $i => $step)
                    @php($tone = $stepTone[$step['state']])
                    <li class="tint flex items-start gap-4 rounded-xl border p-4 {{ $step['state'] === 'pending' ? 'opacity-70' : '' }}" style="--tone: var(--color-{{ $tone }})" @if ($step['state'] !== 'active') aria-disabled="true" @endif @if ($step['state'] === 'active') aria-current="step" @endif data-step="{{ $step['key'] }}" data-state="{{ $step['state'] }}">
                        <span class="tint-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-full">
                            @if ($step['state'] === 'done')<x-icon name="check" class="h-5 w-5" />@else<span class="text-sm font-bold">{{ $i + 1 }}</span>@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="font-medium {{ $step['state'] === 'done' ? 'text-muted line-through' : ($step['state'] === 'pending' ? 'text-muted' : 'text-ink') }}">
                                @if ($step['href'])<a class="link" href="{{ $step['href'] }}">{{ $step['label'] }}</a>@else{{ $step['label'] }}@endif
                                @if ($step['hint'])<x-term :text="$step['hint']" />@endif
                            </div>
                            <div class="mt-0.5 text-xs text-muted">
                                @if ($step['key'] === 'verify' && $step['state'] === 'active' && ! $canVerify){{ __('Ask the project owner to verify the website.') }}@else{{ $stepText[$step['state']] }}@endif
                            </div>
                        </div>
                        <x-badge :color="$tone">{{ $step['state'] === 'done' ? __('Done') : ($step['state'] === 'active' ? __('Up next') : __('Pending')) }}</x-badge>
                    </li>
                @endforeach
            </ol>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <a class="btn-secondary" href="{{ route('crawls.index', $project) }}"><x-icon name="search" class="h-5 w-5" />{{ __('Crawl & Audit') }}</a>
            @can('manageMembers', $project)
                <a class="btn-secondary" href="{{ route('projects.team', $project) }}"><x-icon name="users" class="h-5 w-5" />{{ __('Team') }}</a>
            @endcan
            @can('administer', $project)
                <a class="btn-secondary" href="{{ route('projects.edit', $project) }}"><x-icon name="cog" class="h-5 w-5" />{{ __('Settings') }}</a>
            @endcan
            <form method="POST" action="{{ route('projects.leave', $project) }}" onsubmit="return confirm(@js(__('Leave this project?')))">
                @csrf
                <button class="btn-secondary text-danger"><x-icon name="logout" class="h-5 w-5" />{{ __('Leave project') }}</button>
            </form>
        </div>
    </div>
</x-app-layout>
