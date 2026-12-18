@php($back = \App\Support\AdminBack::here())
<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('Platform users')" :subtitle="__('Accounts, registration requests and status')" icon="users">
        <button type="button" class="btn-secondary" @click="{{ \App\Support\AdminUi::remote('inactive-accounts', route('admin.users.inactive')) }}">{{ __('Inactive accounts') }}</button>
    </x-page-header></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <x-admin.filters :reset="route('admin.users')" :active="$search !== '' || $status !== ''">
            <x-admin.field :label="__('Search')" for="q"><x-text-input id="q" name="q" type="search" icon="search" :value="$search" :placeholder="__('Name or email')" class="w-full" /></x-admin.field>
            <x-admin.field :label="__('Status')" for="status">
                <select id="status" name="status" class="input">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach (['pending' => 'Pending', 'active' => 'Active', 'inactive' => 'Inactive', 'rejected' => 'Rejected'] as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ __($l) }}</option>@endforeach
                </select>
            </x-admin.field>
        </x-admin.filters>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head">
                        <tr><th scope="col" class="px-5 py-3.5">{{ __('Name') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Email') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Status') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Registered') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Projects') }}</th><th scope="col" class="px-5 py-3.5 text-right">{{ __('Action') }}</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $u)
                            @php($s = $u->platformStatus())
                            <tr class="table-row transition hover:bg-canvas">
                                <td class="px-5 py-4 font-semibold text-ink">{{ $u->name }} @if ($u->is_super_admin)<x-badge color="info">{{ __('Super Admin') }}</x-badge>@endif</td>
                                <td class="px-5 py-4 text-ink">{{ $u->email }}</td>
                                <td class="px-5 py-4"><x-badge :color="['pending' => 'warning', 'active' => 'success', 'inactive' => 'danger', 'rejected' => 'neutral'][$s]">{{ __(ucfirst($s)) }}</x-badge></td>
                                <td class="px-5 py-4 text-muted">{{ $u->created_at->format('d-M-Y') }}</td>
                                <td class="px-5 py-4 text-ink">{{ $u->projects_count }}</td>
                                <td class="px-5 py-3 text-right">
                                    <x-crawls.kebab :label="__('Actions for :name', ['name' => $u->name])">
                                        <x-admin.menu-action icon="eye" :on="\App\Support\AdminUi::remote('user-profile', route('admin.users.profile', $u))">{{ __('Manage') }}</x-admin.menu-action>
                                        <x-admin.menu-action icon="users" :on="\App\Support\AdminUi::remote('inactive-accounts', route('admin.users.inactive'))">{{ __('Inactive accounts') }}</x-admin.menu-action>
                                        @unless ($u->is(auth()->user()))
                                            @if (in_array($s, ['pending', 'rejected'], true))
                                                <x-admin.menu-action icon="check-circle" :on="\App\Support\AdminUi::confirm(__('Approve registration'), __('Approve :name? They will be able to sign in.', ['name' => $u->name]), __('Confirm approval'), route('admin.users.approve', $u))">{{ __('Approve') }}</x-admin.menu-action>
                                            @endif
                                            @if ($s === 'pending')
                                                <x-admin.menu-action icon="minus-circle" :danger="true" :on="\App\Support\AdminUi::confirm(__('Reject registration'), __('Reject the registration of :name? They will not be able to sign in.', ['name' => $u->name]), __('Confirm rejection'), route('admin.users.reject', $u), true)">{{ __('Reject') }}</x-admin.menu-action>
                                            @endif
                                            @if ($s === 'inactive')
                                                <x-admin.menu-action icon="check-circle" :on="\App\Support\AdminUi::confirm(__('Activate user'), __('Are you sure you want to activate this user?'), __('Confirm activation'), route('admin.users.activate', $u))">{{ __('Activate') }}</x-admin.menu-action>
                                            @elseif ($s === 'active')
                                                <x-admin.menu-action icon="minus-circle" :danger="true" :on="\App\Support\AdminUi::confirm(__('Deactivate user'), __('Are you sure you want to deactivate this user?'), __('Confirm deactivation'), route('admin.users.deactivate', $u), true)">{{ __('Deactivate') }}</x-admin.menu-action>
                                            @endif
                                        @endunless
                                    </x-crawls.kebab>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-row"><td colspan="6" class="px-5 py-10 text-center text-muted">{{ __('No users found.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $users->links() }}
    </div>

    <x-admin.dialog name="user-profile" :title="__('User profile')" max-width="max-w-3xl"><x-admin.remote name="user-profile" /></x-admin.dialog>
    <x-admin.dialog name="inactive-accounts" :title="__('Inactive accounts')" :subtitle="__('Deactivated accounts and rejected registrations')" max-width="max-w-3xl"><x-admin.remote name="inactive-accounts" /></x-admin.dialog>
</x-admin-layout>
