<x-app-layout>
    <x-slot name="header"><x-page-header :title="$project->name.' — '.__('Team')" :subtitle="__('Manage who can access this project')" icon="users" /></x-slot>
    <div class="mx-auto max-w-4xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head">
                        <tr><th scope="col" class="px-5 py-3.5">{{ __('Member') }}</th><th scope="col" class="px-5 py-3.5">{{ __('Role') }}</th><th scope="col" class="px-5 py-3.5"><span class="sr-only">{{ __('Actions') }}</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($members as $m)
                            <tr class="table-row">
                                <td class="px-5 py-4"><div class="font-semibold text-ink">{{ $m->user->name }}</div><div class="text-muted">{{ $m->user->email }}</div></td>
                                <td class="px-5 py-4">
                                    <form method="POST" action="{{ route('projects.team.role', [$project, $m->id]) }}" class="flex items-center gap-2">
                                        @csrf @method('PATCH')
                                        <label class="sr-only" for="role-{{ $m->id }}">{{ __('Role') }}</label>
                                        <select id="role-{{ $m->id }}" name="role" class="input w-auto py-2">
                                            @foreach ($roles as $r)
                                                <option value="{{ $r->value }}" @selected($m->role === $r)>{{ $r->label() }}</option>
                                            @endforeach
                                        </select>
                                        <x-secondary-button type="submit" class="py-2">{{ __('Save') }}</x-secondary-button>
                                    </form>
                                </td>
                                <td class="px-5 py-4 text-right">
                                    <form method="POST" action="{{ route('projects.team.remove', [$project, $m->id]) }}" onsubmit="return confirm(@js(__('Remove this member?')))">
                                        @csrf @method('DELETE')
                                        <button class="font-medium text-danger hover:underline">{{ __('Remove') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <form method="POST" action="{{ route('projects.team.invite', $project) }}" class="card space-y-4 p-6">
            @csrf
            <h2 class="text-lg font-bold text-ink">{{ __('Invite a team member') }}</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <x-input-label for="invite_email" :value="__('Email')" />
                    <x-text-input id="invite_email" name="email" type="email" icon="mail" class="mt-1.5 block w-full" :value="old('email')" required />
                    <x-input-error class="mt-2" :messages="$errors->get('email')" />
                </div>
                <div>
                    <x-input-label for="invite_role" :value="__('Role')" />
                    <select id="invite_role" name="role" class="input mt-1.5">
                        @foreach ($inviteRoles as $r)
                            <option value="{{ $r->value }}" @selected(old('role') === $r->value)>{{ $r->label() }}</option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2" :messages="$errors->get('role')" />
                </div>
            </div>
            <x-primary-button>{{ __('Send invitation') }}</x-primary-button>
        </form>

        <div class="card p-6">
            <h2 class="text-lg font-bold text-ink">{{ __('Pending invitations') }}</h2>
            @forelse ($pending as $inv)
                <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4 text-sm first:border-t-0 first:pt-0">
                    <div class="flex flex-wrap items-center gap-2 text-ink">{{ $inv->email }} <x-role-badge :role="$inv->role" /> <span class="text-muted">{{ __('expires') }} {{ $inv->expires_at->format('Y-m-d') }}</span></div>
                    <div class="flex gap-4">
                        <form method="POST" action="{{ route('projects.team.resend', [$project, $inv]) }}">@csrf<button class="link">{{ __('Resend') }}</button></form>
                        <form method="POST" action="{{ route('projects.team.revoke', [$project, $inv]) }}">@csrf @method('DELETE')<button class="font-medium text-danger hover:underline">{{ __('Revoke') }}</button></form>
                    </div>
                </div>
            @empty
                <p class="mt-2 text-sm text-muted">{{ __('No pending invitations.') }}</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
