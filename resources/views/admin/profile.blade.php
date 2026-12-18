<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('My profile')" :subtitle="__('Your administrator account')" icon="user" /></x-slot>
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="card p-6">
            <div class="flex items-center gap-4">
                <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-action text-xl font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($account->name, 0, 2)) }}</span>
                <div class="min-w-0"><h2 class="truncate text-lg font-semibold text-ink">{{ $account->name }}</h2><p class="truncate text-muted">{{ $account->email }}</p><x-badge color="info" class="mt-1">{{ __('Super Admin') }}</x-badge></div>
            </div>
            <dl class="mt-6 divide-y divide-line text-sm">
                @foreach ([
                    __('Full name') => $account->name,
                    __('Email') => $account->email,
                    __('Role') => __('Super Admin'),
                    __('Email verification') => $account->email_verified_at ? __('Verified on :d', ['d' => $account->email_verified_at->format('d-M-Y')]) : __('Not verified'),
                    __('Account created') => $account->created_at->format('d-M-Y, g:i a'),
                    __('Status') => __('Active'),
                ] as $k => $v)
                    <div class="grid gap-1 py-3 sm:grid-cols-[12rem_1fr] sm:gap-4"><dt class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $k }}</dt><dd class="text-ink">{{ $v }}</dd></div>
                @endforeach
            </dl>
        </div>
    </div>
</x-admin-layout>
