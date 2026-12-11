<x-admin-layout :back="\App\Support\AdminBack::url(request(), 'admin.problems')">
    <x-slot name="header"><x-page-header :title="$problem->title" :subtitle="\Illuminate\Support\Str::headline($problem->type->value)" icon="exclamation" /></x-slot>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @if ($problem->last_action_error)<div class="alert" style="--badge-color: var(--color-danger)" role="alert">{{ __('The last action failed and the problem stays open:') }} {{ $problem->last_action_error }}</div>@endif
        <x-crawls.panel tone="warning" icon="exclamation" :title="__('Details')" :subtitle="__('Error text is redacted. Actions here never change SEO content, approved actions or integrations of a project.')">
            <dl class="grid gap-3 text-ink sm:grid-cols-2">
                <div><dt class="text-xs uppercase text-muted">{{ __('Status') }}</dt><dd>{{ \Illuminate\Support\Str::headline($problem->status->value) }}</dd></div>
                <div><dt class="text-xs uppercase text-muted">{{ __('Occurrences') }}</dt><dd>{{ $problem->occurrences }}</dd></div>
                <div><dt class="text-xs uppercase text-muted">{{ __('First detected') }}</dt><dd>{{ $problem->first_detected_at->format('d-M-Y, g:i a') }}</dd></div>
                <div><dt class="text-xs uppercase text-muted">{{ __('Last detected') }}</dt><dd>{{ $problem->last_detected_at->format('d-M-Y, g:i a') }}</dd></div>
                @if ($problem->project_id)<div><dt class="text-xs uppercase text-muted">{{ __('Project') }}</dt><dd><a class="underline" href="{{ route('admin.projects.show', $problem->project_id) }}">#{{ $problem->project_id }}</a></dd></div>@endif
                @if ($problem->user_id)<div><dt class="text-xs uppercase text-muted">{{ __('Account') }}</dt><dd><a class="underline" href="{{ route('admin.users.show', $problem->user_id) }}">#{{ $problem->user_id }}</a></dd></div>@endif
            </dl>
            @if ($problem->details)<div class="mt-4 rounded-xl bg-canvas p-3">@include('admin.partials.readable', ['data' => $problem->details])</div>@endif
            @if ($problem->resolution_note)<p class="mt-3 text-ink">{{ __('Resolution note') }}: {{ $problem->resolution_note }}</p>@endif
        </x-crawls.panel>
        @if ($problem->status->value !== 'resolved')
            <x-crawls.panel tone="info" icon="cog" :title="__('Actions')">
                <form method="POST" action="{{ route('admin.problems.action', $problem) }}" class="space-y-3">
                    @csrf
                    <div><label for="note" class="text-xs text-muted">{{ __('Note (optional, kept with the resolution)') }}</label><input id="note" name="note" class="input" maxlength="1000"></div>
                    <div class="flex flex-wrap gap-2">
                        @if ($problem->type->value === 'failed_job')<button name="action" value="retry_failed_job" class="btn-primary">{{ __('Restart failed job') }}</button>@endif
                        @if ($problem->type->value === 'locked_account')<button name="action" value="unlock_account" class="btn-primary">{{ __('Unlock account') }}</button>@endif
                        @if ($problem->status->value === 'open')<button name="action" value="mark_waiting" class="btn-secondary">{{ __('Mark as waiting (outside cause)') }}</button>@else<button name="action" value="reopen" class="btn-secondary">{{ __('Reopen') }}</button>@endif
                        <button name="action" value="mark_resolved" class="btn-secondary">{{ __('Mark as resolved') }}</button>
                    </div>
                </form>
            </x-crawls.panel>
        @endif
    </div>
</x-admin-layout>
