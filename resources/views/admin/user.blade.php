<x-admin-layout :back="$back">
    <x-slot name="header"><x-page-header :title="$account->name" :subtitle="$account->email" icon="user" /></x-slot>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @error('user')<div class="alert" style="--badge-color: var(--color-danger)" role="alert">{{ $message }}</div>@enderror
        @error('role')<div class="alert" style="--badge-color: var(--color-danger)" role="alert">{{ $message }}</div>@enderror

        <x-crawls.panel tone="info" icon="user" :title="__('Account')" :subtitle="__('Status and sign-in controls. Deactivating signs the person out everywhere.')">
            @php($st = $account->platformStatus())
            <p class="mb-3 text-ink">{{ __('Status') }}: <x-badge :color="['pending' => 'warning', 'active' => 'success', 'inactive' => 'danger', 'rejected' => 'neutral'][$st]">{{ __(ucfirst($st)) }}</x-badge>
                @if ($account->is_super_admin)<x-badge color="info">{{ __('Super Admin') }}</x-badge>@endif</p>
            @if (! $account->is_super_admin || ! $account->is(auth()->user()))
                <div class="flex flex-wrap gap-2">
                    @if (in_array($st, ['pending', 'rejected'], true) && ! $account->is(auth()->user()))
                        <button type="button" class="btn-primary" @click="{{ \App\Support\AdminUi::confirm(__('Approve registration'), __('Approve :name? They will be able to sign in.', ['name' => $account->name]), __('Confirm approval'), route('admin.users.approve', $account)) }}">{{ __('Approve') }}</button>
                    @endif
                    @if ($st === 'pending' && ! $account->is(auth()->user()))
                        <button type="button" class="btn-danger" @click="{{ \App\Support\AdminUi::confirm(__('Reject registration'), __('Reject the registration of :name? They will not be able to sign in.', ['name' => $account->name]), __('Confirm rejection'), route('admin.users.reject', $account), true) }}">{{ __('Reject') }}</button>
                    @endif
                    @if ($st === 'inactive')
                        <button type="button" class="btn-primary" @click="{{ \App\Support\AdminUi::confirm(__('Activate user'), __('Are you sure you want to activate this user?'), __('Confirm activation'), route('admin.users.activate', $account)) }}">{{ __('Activate') }}</button>
                    @elseif ($st === 'active' && ! $account->is(auth()->user()))
                        <button type="button" class="btn-secondary" @click="{{ \App\Support\AdminUi::confirm(__('Deactivate user'), __('Are you sure you want to deactivate this user?'), __('Confirm deactivation'), route('admin.users.deactivate', $account), true) }}">{{ __('Deactivate') }}</button>
                    @endif
                    <form method="POST" action="{{ route('admin.users.unlock', $account) }}">@csrf<button class="btn-secondary">{{ __('Unlock sign-in') }}</button></form>
                    @if (! $account->is(auth()->user()))
                        <button type="button" class="btn-danger" @disabled($blocking->isNotEmpty()) @click="{{ \App\Support\AdminUi::confirm(__('Delete account'), __('Delete this account permanently? Audit entries are kept.'), __('Confirm deletion'), route('admin.users.destroy', $account), true, 'DELETE') }}">{{ __('Delete') }}</button>
                    @endif
                </div>
            @endif
            @if ($blocking->isNotEmpty())
                <p class="mt-3 text-sm text-muted">{{ __('Deletion is blocked: this user is the last Account Owner of') }} {{ $blocking->pluck('name')->implode(', ') }}.</p>
            @endif
        </x-crawls.panel>

        <x-crawls.panel tone="success" icon="users" :title="__('Project roles')" :subtitle="__('Corrects a role in one project through the same rules as team management; the last Account Owner cannot be demoted.')">
            @forelse ($memberships as $m)
                <form method="POST" action="{{ route('admin.users.role', [$account, $m]) }}" class="flex flex-wrap items-center gap-3 border-t border-line py-3 first:border-t-0">
                    @csrf @method('PATCH')
                    <span class="min-w-0 flex-1 font-medium text-ink">{{ $m->project?->name ?? __('Deleted project') }} <span class="text-muted">{{ $m->project?->domain }}</span></span>
                    <label for="role-{{ $m->id }}" class="sr-only">{{ __('Role') }}</label>
                    <select id="role-{{ $m->id }}" name="role" class="input w-auto">
                        @foreach ($roles as $r)<option value="{{ $r->value }}" @selected($m->role === $r)>{{ \Illuminate\Support\Str::headline($r->value) }}</option>@endforeach
                    </select>
                    <button class="btn-secondary">{{ __('Change role') }}</button>
                </form>
            @empty
                <p class="text-muted">{{ __('This user is not a member of any project.') }}</p>
            @endforelse
        </x-crawls.panel>
    </div>
</x-admin-layout>
