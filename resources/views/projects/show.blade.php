<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$project->name" :subtitle="$project->domain" icon="globe">
            <x-role-badge :role="$role" />
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="card p-5">
                <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Website') }}</dt>
                <dd class="mt-2 truncate text-lg font-bold text-ink">{{ $project->domain }}</dd>
            </div>
            <div class="card p-5">
                <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Verification') }}</dt>
                <dd class="mt-2">
                    @if ($project->isVerified())
                        <x-badge color="success"><x-icon name="check-circle" class="h-4 w-4" />{{ __('Verified') }}</x-badge>
                    @else
                        <x-badge color="warning"><x-icon name="exclamation" class="h-4 w-4" />{{ __('Pending') }}</x-badge>
                    @endif
                </dd>
            </div>
            <div class="card p-5">
                <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Business type') }}</dt>
                <dd class="mt-2 text-lg font-bold text-ink">{{ $project->business_type?->label() }}</dd>
            </div>
            <div class="card p-5">
                <dt class="text-xs font-semibold uppercase tracking-wider text-muted">{{ __('Your role') }}</dt>
                <dd class="mt-2"><x-role-badge :role="$role" /></dd>
            </div>
        </dl>

        <div class="card p-6">
            <h2 class="text-lg font-bold text-ink">{{ __('Next steps') }}</h2>
            <ol class="mt-4 space-y-3 text-sm">
                <li class="flex items-start gap-3 {{ $project->isVerified() ? 'text-muted line-through' : 'text-ink' }}">
                    <x-icon :name="$project->isVerified() ? 'check-circle' : 'minus-circle'" class="mt-0.5 h-5 w-5 shrink-0 {{ $project->isVerified() ? 'text-success' : 'text-muted' }}" />
                    <span>
                        @if (! $project->isVerified() && auth()->user()->can('administer', $project))
                            <a class="link" href="{{ route('projects.edit', $project) }}#verification">{{ __('Verify that you own the website') }}</a>
                        @else
                            {{ __('Verify that you own the website') }}
                        @endif
                        <x-term :text="__('Verification proves you own the site, so we only analyse and change websites you control.')" /></span>
                </li>
                @php($hasCrawl = $project->crawls()->where('status', 'completed')->exists())
                <li class="flex items-start gap-3 {{ $hasCrawl ? 'text-muted line-through' : 'text-ink' }}">
                    <x-icon :name="$hasCrawl ? 'check-circle' : 'minus-circle'" class="mt-0.5 h-5 w-5 shrink-0 {{ $hasCrawl ? 'text-success' : 'text-muted' }}" />
                    <span>
                        @if ($project->isVerified())
                            <a class="link" href="{{ route('crawls.index', $project) }}">{{ __('Run your first crawl to analyse the pages of the site') }}</a>
                        @else
                            {{ __('Run your first crawl to analyse the pages of the site') }}
                        @endif
                    </span>
                </li>
            </ol>
        </div>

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
