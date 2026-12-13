<x-app-layout>
    <x-slot name="header"><x-page-header :title="$project->name.' — '.__('Team')" :subtitle="__('Manage who can access this project')" icon="users" /></x-slot>
    @if (session('invitation_link'))
        @php($link = session('invitation_link'))
        {{-- Email is not connected: the one-time link is shown here, to this Owner only, for manual sharing. --}}
        <x-modal name="invitation-link" :show="true" maxWidth="lg" focusable>
            <div class="space-y-4 p-6" x-data="{ copied: false, failed: false, copy() {
                const url = this.$refs.url.value;
                const done = () => { this.copied = true; this.failed = false; };
                const fallback = () => { this.$refs.url.select(); try { document.execCommand('copy') ? done() : (this.failed = true); } catch (e) { this.failed = true; } };
                if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(url).then(done, fallback); } else { fallback(); }
            } }" role="dialog" aria-labelledby="invitation-link-title">
                <h2 id="invitation-link-title" class="flex items-center gap-2 text-lg font-bold text-ink"><x-icon name="mail" class="h-5 w-5 text-action" />{{ __('Invitation link ready') }}</h2>
                <div class="alert text-sm" style="--badge-color: var(--color-info)">
                    {{ __('Email service is not connected yet. Therefore, this invitation link has been generated for manual sharing. Copy this link and share it with the intended team member to complete their registration and join your project.') }}
                </div>
                <p class="text-sm text-muted">{{ $link['email'] }} · {{ $link['role'] }} · {{ __('expires') }} {{ $link['expires'] }}</p>
                <div>
                    <label class="sr-only" for="invitation-link-url">{{ __('Invitation link') }}</label>
                    <input id="invitation-link-url" x-ref="url" type="text" readonly class="input w-full font-mono text-xs" value="{{ $link['url'] }}" @focus="$event.target.select()">
                </div>
                <p x-show="copied" x-cloak class="flex items-center gap-2 text-sm font-medium text-success" role="status"><x-icon name="check-circle" class="h-5 w-5" />{{ __('Link copied to clipboard.') }}</p>
                <p x-show="failed" x-cloak class="text-sm text-danger" role="alert">{{ __('Copy is not available in this browser. Select the link and copy it manually.') }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <x-primary-button type="button" @click="copy()">{{ __('Copy link') }}</x-primary-button>
                    <x-secondary-button type="button" x-on:click="$dispatch('close')">{{ __('Close') }}</x-secondary-button>
                </div>
            </div>
        </x-modal>
    @endif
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
                        <form method="POST" action="{{ route('projects.team.resend', [$project, $inv]) }}">@csrf<button class="link">{{ __('New link') }}</button></form>
                        <form method="POST" action="{{ route('projects.team.revoke', [$project, $inv]) }}">@csrf @method('DELETE')<button class="font-medium text-danger hover:underline">{{ __('Revoke') }}</button></form>
                    </div>
                </div>
            @empty
                <p class="mt-2 text-sm text-muted">{{ __('No pending invitations.') }}</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
