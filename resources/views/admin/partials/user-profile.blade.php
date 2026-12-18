{{-- Manage modal body: everything the platform stores about one account. Actions go through the shared confirmation dialog. --}}
@php
    $s = $account->platformStatus();
    $self = $account->is(auth()->user());
@endphp
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div class="min-w-0"><p class="truncate text-base font-semibold text-ink">{{ $account->name }}</p><p class="truncate text-muted">{{ $account->email }}</p></div>
    <x-badge :color="['pending' => 'warning', 'active' => 'success', 'inactive' => 'danger', 'rejected' => 'neutral'][$s]">{{ __(ucfirst($s)) }}</x-badge>
</div>
@php
    $rows = [
        __('Account ID') => '#'.$account->id,
        __('Role') => $account->is_super_admin ? __('Super Admin') : __('Account'),
        __('Registered') => $account->created_at->format('d-M-Y, g:i a'),
        __('Email verification') => $account->email_verified_at ? __('Verified on :d', ['d' => $account->email_verified_at->format('d-M-Y')]) : __('Not verified'),
        __('Registration review') => match ($account->approval_status) {
            'pending' => __('Waiting for approval'),
            'rejected' => __('Rejected').($account->approval_decided_at ? ' · '.$account->approval_decided_at->format('d-M-Y') : '').($approver ? ' · '.$approver->name : ''),
            default => __('Approved').($account->approval_decided_at ? ' · '.$account->approval_decided_at->format('d-M-Y') : '').($approver ? ' · '.$approver->name : ''),
        },
        __('Account activation') => $account->isSuspended() ? __('Inactive since :d', ['d' => $account->suspended_at->format('d-M-Y')]) : __('Active'),
        __('Plan') => $account->subscription?->plan?->name ?? __('Free (default)'),
        __('Scheduled plan change') => $account->subscription?->pendingPlan ? $account->subscription->pendingPlan->name.' · '.$account->subscription->pending_effective_at?->format('d-M-Y') : '—',
        __('Projects') => $memberships->count(),
    ];
@endphp
<dl class="divide-y divide-line">
    @foreach ($rows as $k => $v)
        <div class="grid gap-1 py-2.5 sm:grid-cols-[12rem_1fr] sm:gap-4"><dt class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $k }}</dt><dd class="text-ink">{{ $v }}</dd></div>
    @endforeach
</dl>
<h3 class="mb-2 mt-5 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('Project roles') }}</h3>
@forelse ($memberships as $m)
    <div class="flex items-center justify-between gap-3 border-t border-line py-2 first:border-t-0"><span class="min-w-0 truncate text-ink">{{ $m->project?->name ?? __('Deleted project') }} <span class="text-muted">{{ $m->project?->domain }}</span></span><x-badge color="info">{{ \Illuminate\Support\Str::headline($m->role->value) }}</x-badge></div>
@empty
    <p class="text-muted">{{ __('This account is not a member of any project.') }}</p>
@endforelse

<div class="-mx-6 -mb-5 mt-6 flex flex-wrap items-center justify-end gap-2 border-t border-line bg-canvas px-6 py-4">
    <a href="{{ route('admin.users.show', [$account, 'back' => \App\Support\AdminBack::url(request(), 'admin.users')]) }}" class="btn-secondary mr-auto">{{ __('Open full page') }}</a>
    @if (! $self)
        @if (in_array($s, ['pending', 'rejected'], true))
            <button type="button" class="btn-primary" @click="$dispatch('close-modal', 'user-profile'); $store.adminUi.confirm({ title: @js(__('Approve registration')), message: @js(__('Approve :name? They will be able to sign in.', ['name' => $account->name])), label: @js(__('Confirm approval')), action: @js(route('admin.users.approve', $account)) })">{{ __('Approve') }}</button>
            @if ($s === 'pending')
                <button type="button" class="btn-danger" @click="$dispatch('close-modal', 'user-profile'); $store.adminUi.confirm({ title: @js(__('Reject registration')), message: @js(__('Reject the registration of :name? They will not be able to sign in.', ['name' => $account->name])), label: @js(__('Confirm rejection')), danger: true, action: @js(route('admin.users.reject', $account)) })">{{ __('Reject') }}</button>
            @endif
        @elseif ($s === 'inactive')
            <button type="button" class="btn-primary" @click="$dispatch('close-modal', 'user-profile'); $store.adminUi.confirm({ title: @js(__('Activate user')), message: @js(__('Are you sure you want to activate this user?')), label: @js(__('Confirm activation')), action: @js(route('admin.users.activate', $account)) })">{{ __('Activate') }}</button>
        @else
            <button type="button" class="btn-danger" @click="$dispatch('close-modal', 'user-profile'); $store.adminUi.confirm({ title: @js(__('Deactivate user')), message: @js(__('Are you sure you want to deactivate this user?')), label: @js(__('Confirm deactivation')), danger: true, action: @js(route('admin.users.deactivate', $account)) })">{{ __('Deactivate') }}</button>
        @endif
    @endif
</div>
