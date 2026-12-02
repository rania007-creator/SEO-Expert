<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold leading-tight text-gray-800">{{ $project->name }} — {{ __('Team') }}</h1></x-slot>
    <div class="py-8">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">{{ __('Member') }}</th><th class="px-4 py-3">{{ __('Role') }}</th><th class="px-4 py-3"><span class="sr-only">{{ __('Actions') }}</span></th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($members as $m)
                            <tr>
                                <td class="px-4 py-3"><div class="font-medium">{{ $m->user->name }}</div><div class="text-gray-500">{{ $m->user->email }}</div></td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('projects.team.role', [$project, $m->id]) }}" class="flex items-center gap-2">
                                        @csrf @method('PATCH')
                                        <label class="sr-only" for="role-{{ $m->id }}">{{ __('Role') }}</label>
                                        <select id="role-{{ $m->id }}" name="role" class="text-sm border-gray-300 rounded-md">
                                            @foreach ($roles as $r)
                                                <option value="{{ $r->value }}" @selected($m->role === $r)>{{ $r->label() }}</option>
                                            @endforeach
                                        </select>
                                        <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
                                    </form>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('projects.team.remove', [$project, $m->id]) }}" onsubmit="return confirm(@js(__('Remove this member?')))">
                                        @csrf @method('DELETE')
                                        <button class="text-red-700 hover:underline">{{ __('Remove') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('projects.team.invite', $project) }}" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                @csrf
                <h2 class="text-lg font-medium text-gray-900">{{ __('Invite a team member') }}</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <x-input-label for="invite_email" :value="__('Email')" />
                        <x-text-input id="invite_email" name="email" type="email" class="mt-1 block w-full" :value="old('email')" required />
                        <x-input-error class="mt-2" :messages="$errors->get('email')" />
                    </div>
                    <div>
                        <x-input-label for="invite_role" :value="__('Role')" />
                        <select id="invite_role" name="role" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            @foreach ($inviteRoles as $r)
                                <option value="{{ $r->value }}" @selected(old('role') === $r->value)>{{ $r->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('role')" />
                    </div>
                </div>
                <x-primary-button>{{ __('Send invitation') }}</x-primary-button>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h2 class="text-lg font-medium text-gray-900">{{ __('Pending invitations') }}</h2>
                @forelse ($pending as $inv)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                        <div>{{ $inv->email }} <x-role-badge :role="$inv->role" /> <span class="text-gray-500">{{ __('expires') }} {{ $inv->expires_at->format('Y-m-d') }}</span></div>
                        <div class="flex gap-3">
                            <form method="POST" action="{{ route('projects.team.resend', [$project, $inv]) }}">@csrf<button class="text-indigo-700 hover:underline">{{ __('Resend') }}</button></form>
                            <form method="POST" action="{{ route('projects.team.revoke', [$project, $inv]) }}">@csrf @method('DELETE')<button class="text-red-700 hover:underline">{{ __('Revoke') }}</button></form>
                        </div>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-gray-500">{{ __('No pending invitations.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
