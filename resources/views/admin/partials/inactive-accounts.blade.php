{{-- Inactive accounts modal body: deactivated accounts and rejected registrations. --}}
@forelse ($accounts as $a)
    @php($s = $a->platformStatus())
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line py-3 first:border-t-0">
        <div class="min-w-0"><p class="truncate font-medium text-ink">{{ $a->name }}</p><p class="truncate text-xs text-muted">{{ $a->email }} · {{ $s === 'rejected' ? __('rejected :d', ['d' => $a->approval_decided_at?->format('d-M-Y')]) : __('inactive since :d', ['d' => $a->suspended_at?->format('d-M-Y')]) }}</p></div>
        <div class="flex shrink-0 items-center gap-2">
            <x-badge :color="$s === 'rejected' ? 'neutral' : 'danger'">{{ __(ucfirst($s)) }}</x-badge>
            <button type="button" class="btn-secondary" @click="$dispatch('close-modal', 'inactive-accounts'); $dispatch('remote-load', { name: 'user-profile', url: @js(route('admin.users.profile', $a)) })">{{ __('Manage') }}</button>
            @if (! $a->is(auth()->user()))
                <button type="button" class="btn-primary" @click="$dispatch('close-modal', 'inactive-accounts'); $store.adminUi.confirm({ title: @js($s === 'rejected' ? __('Approve registration') : __('Activate user')), message: @js($s === 'rejected' ? __('Approve :name? They will be able to sign in.', ['name' => $a->name]) : __('Are you sure you want to activate this user?')), label: @js($s === 'rejected' ? __('Confirm approval') : __('Confirm activation')), action: @js($s === 'rejected' ? route('admin.users.approve', $a) : route('admin.users.activate', $a)) })">{{ $s === 'rejected' ? __('Approve') : __('Activate') }}</button>
            @endif
        </div>
    </div>
@empty
    <p class="py-8 text-center text-muted">{{ __('There are no inactive accounts.') }}</p>
@endforelse
