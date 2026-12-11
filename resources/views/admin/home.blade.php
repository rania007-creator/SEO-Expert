<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('Platform overview')" :subtitle="__('Accounts, projects and health of the whole platform. Project content stays private to project members.')" icon="shield-check" /></x-slot>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-info-card :label="__('Accounts')" icon="users" tone="info" :hint="__(':n new in 7 days', ['n' => $counts['new_week']])"><a href="{{ route('admin.users') }}" class="hover:underline">{{ $counts['users'] }}</a></x-info-card>
            <x-info-card :label="__('Pending approval')" icon="user" :tone="$counts['pending'] ? 'warning' : 'neutral'" :hint="__('Registrations waiting for you')"><a href="{{ route('admin.users', ['status' => 'pending']) }}" class="hover:underline">{{ $counts['pending'] }}</a></x-info-card>
            <x-info-card :label="__('Active accounts')" icon="check-circle" tone="success" :hint="__(':n inactive', ['n' => $counts['inactive']])"><a href="{{ route('admin.users', ['status' => 'active']) }}" class="hover:underline">{{ $counts['active'] }}</a></x-info-card>
            <x-info-card :label="__('Projects')" icon="folder" tone="success" :hint="__(':v verified · :i inactive', ['v' => $counts['verified'], 'i' => $counts['inactive_projects']])"><a href="{{ route('admin.projects') }}" class="hover:underline">{{ $counts['projects'] }}</a></x-info-card>
            <x-info-card :label="__('Crawls (7 days)')" icon="search" tone="info">{{ $counts['crawls_week'] }}</x-info-card>
            <x-info-card :label="__('Open problems')" icon="exclamation" :tone="$counts['problems'] ? 'warning' : 'neutral'"><a href="{{ route('admin.problems', ['status' => 'open']) }}" class="hover:underline">{{ $counts['problems'] }}</a></x-info-card>
            <x-info-card :label="__('Open alerts')" icon="bell" :tone="$counts['alerts'] ? 'danger' : 'neutral'"><a href="{{ route('admin.alerts', ['status' => 'open']) }}" class="hover:underline">{{ $counts['alerts'] }}</a></x-info-card>
            <x-info-card :label="__('Plans in use')" icon="table" tone="neutral" :hint="$plans->where('is_active', true)->pluck('name')->implode(' · ')"><a href="{{ route('admin.subscriptions') }}" class="hover:underline">{{ $plans->where('is_active', true)->count() }}</a></x-info-card>
        </dl>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-crawls.panel tone="warning" icon="user" :title="__('Registrations waiting for approval')">
                @forelse ($pendingUsers as $u)
                    <a href="{{ route('admin.users.show', [$u, 'back' => \App\Support\AdminBack::here()]) }}" class="flex items-center justify-between gap-3 border-t border-line py-3 first:border-t-0 hover:text-action">
                        <span class="min-w-0"><span class="block truncate font-medium text-ink">{{ $u->name }}</span><span class="block truncate text-xs text-muted">{{ $u->email }}</span></span>
                        <span class="shrink-0 text-xs text-muted">{{ $u->created_at->format('d-M-Y') }}</span>
                    </a>
                @empty
                    <p class="text-muted">{{ __('No registration is waiting.') }}</p>
                @endforelse
            </x-crawls.panel>

            <x-crawls.panel tone="danger" icon="bell" :title="__('Open platform alerts')">
                @forelse ($recentAlerts as $a)
                    <div class="border-t border-line py-3 first:border-t-0"><p class="font-medium text-ink">{{ $a->title }}</p><p class="text-xs text-muted">{{ $a->last_triggered_at->format('d-M-Y, g:i a') }} · {{ \Illuminate\Support\Str::headline($a->type->value) }}</p></div>
                @empty
                    <p class="text-muted">{{ __('No open alerts.') }}</p>
                @endforelse
            </x-crawls.panel>

            <x-crawls.panel tone="info" icon="table" :title="__('Accounts per plan')" :subtitle="__('An account without a subscription uses the Free plan.')">
                @foreach ($plans as $p)
                    <div class="flex items-center justify-between border-t border-line py-2.5 first:border-t-0"><span class="font-medium text-ink">{{ $p->name }} @unless ($p->is_active)<x-badge>{{ __('Inactive') }}</x-badge>@endunless</span><span class="text-muted">{{ $p->slug === 'free' ? $onFree : $p->subscriptions_count }}</span></div>
                @endforeach
            </x-crawls.panel>

            <x-crawls.panel tone="neutral" icon="document" :title="__('Recent platform activity')">
                @forelse ($recentAudit as $log)
                    <a href="{{ route('admin.audit.show', [$log->id, 'back' => \App\Support\AdminBack::here()]) }}" class="flex items-center justify-between gap-3 border-t border-line py-2.5 first:border-t-0 hover:text-action">
                        <span class="min-w-0 truncate font-medium text-ink">{{ \Illuminate\Support\Str::headline(str_replace('.', ' ', $log->event)) }}</span><span class="shrink-0 text-xs text-muted">{{ $log->created_at->format('d-M, H:i') }}</span>
                    </a>
                @empty
                    <p class="text-muted">{{ __('Nothing recorded yet.') }}</p>
                @endforelse
                <a href="{{ route('admin.audit') }}" class="mt-3 inline-block text-sm font-semibold text-action hover:underline">{{ __('Open the platform audit') }}</a>
            </x-crawls.panel>
        </div>
    </div>
</x-admin-layout>
