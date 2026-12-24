{{-- Module 10: one action's website change: preview (read only), the before/after log of every write and rollback, and the rollback button. --}}
<x-app-layout>
    <x-slot name="header"><x-page-header :title="$action->title" :subtitle="$action->type->label().' · '.$action->status->label()" icon="globe" /></x-slot>

    <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @include('website._tabs')
        <a href="{{ route('website.changes', $project) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-action hover:underline"><x-icon name="arrow-left" class="h-4 w-4" />{{ __('All website changes') }}</a>

        <section class="card space-y-3 p-6" aria-labelledby="action-title">
            <h2 id="action-title" class="text-lg font-bold text-ink">{{ __('Approved change') }}</h2>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-muted">{{ __('Page') }}</dt><dd class="break-all text-ink">{{ $action->target_ref }}</dd></div>
                <div><dt class="text-muted">{{ __('Risk') }}</dt><dd class="text-ink">{{ ucfirst($action->risk_level) }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-muted">{{ __('Approved value') }}</dt><dd class="whitespace-pre-wrap break-words text-ink">{{ $action->effectiveValue() }}</dd></div>
                @if ($action->rolled_back_at)<div><dt class="text-muted">{{ __('Rolled back') }}</dt><dd class="text-ink">{{ $action->rolled_back_at->diffForHumans() }}</dd></div>@endif
            </dl>
            @if ($reason)<p class="text-sm text-muted">{{ __('Not applied automatically:') }} {{ $reason }}</p>@endif
            <div class="flex flex-wrap gap-2">
                @if ($canPreview && ! $reason)
                    <form method="POST" action="{{ route('website.changes.preview', [$project, $action->id]) }}">@csrf<button type="submit" class="btn-secondary">{{ __('Preview on website') }}</button></form>
                @endif
                @if ($canRollback)
                    <form method="POST" action="{{ route('website.changes.rollback', [$project, $action->id]) }}" class="flex flex-wrap items-center gap-3" onsubmit="return confirm(@js(__('Put the previous value back on the website?')))">
                        @csrf
                        <button type="submit" class="btn-danger">{{ __('Roll back') }}</button>
                        @if ($canForce)<label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" name="force" value="1"> {{ __('Force, even if the page was edited after the change') }}</label>@endif
                    </form>
                @endif
            </div>
        </section>

        @if ($preview)
            <x-crawls.panel :tone="$preview['ok'] ? 'info' : 'danger'" icon="eye" :title="__('Preview')" :subtitle="$preview['message']">
                @if ($preview['ok'])
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><p class="text-xs text-muted">{{ __('Now on the website') }}</p><pre class="mt-1 whitespace-pre-wrap break-words rounded-lg border border-line bg-canvas p-3 text-xs text-ink">{{ $preview['before'] }}</pre></div>
                        <div><p class="text-xs text-muted">{{ __('After the change') }}</p><pre class="mt-1 whitespace-pre-wrap break-words rounded-lg border border-line bg-canvas p-3 text-xs text-ink">{{ $preview['after'] }}</pre></div>
                    </div>
                @endif
            </x-crawls.panel>
        @endif

        <section class="card overflow-hidden" aria-labelledby="log-title">
            <h2 id="log-title" class="px-6 pt-6 text-lg font-bold text-ink">{{ __('Website change log') }}</h2>
            <p class="px-6 pt-1 text-sm text-muted">{{ __('The previous value is stored before every write.') }}</p>
            @if ($logs->isEmpty())
                <p class="px-6 py-8 text-center text-sm text-muted">{{ __('Nothing has been sent to the website for this action yet.') }}</p>
            @else
                <ul class="mt-4 divide-y divide-line border-t border-line">
                    @foreach ($logs as $log)
                        <li class="space-y-2 px-6 py-4 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-badge :color="['written' => 'success', 'already' => 'info', 'pending' => 'neutral'][$log->status] ?? 'danger'">{{ \App\Http\Controllers\Execution\WebsiteChangesController::statusText($log->status) }}</x-badge>
                                <span class="font-semibold text-ink">{{ $log->kind === 'rollback' ? __('Rollback') : __('Execution') }}</span>
                                <span class="text-muted">{{ $log->created_at?->format('Y-m-d H:i') }}@if ($log->user) · {{ $log->user->name }}@endif @if ($log->field) · {{ $log->field }}@endif</span>
                            </div>
                            @if ($log->error)<p class="text-danger">{{ $log->error }}</p>@endif
                            @if ($log->display_before !== null || $log->display_after !== null)
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div><p class="text-xs text-muted">{{ __('Before') }}</p><pre class="mt-1 whitespace-pre-wrap break-words rounded-lg border border-line bg-canvas p-3 text-xs text-ink">{{ $log->display_before }}</pre></div>
                                    <div><p class="text-xs text-muted">{{ __('After') }}</p><pre class="mt-1 whitespace-pre-wrap break-words rounded-lg border border-line bg-canvas p-3 text-xs text-ink">{{ $log->display_after }}</pre></div>
                                </div>
                            @endif
                            @if ($log->request_summary)<details class="text-xs text-muted"><summary class="cursor-pointer">{{ __('Requests') }}</summary><pre class="mt-1 whitespace-pre-wrap">{{ $log->request_summary }}</pre></details>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card overflow-hidden" aria-labelledby="runs-title">
            <h2 id="runs-title" class="px-6 pt-6 text-lg font-bold text-ink">{{ __('Runs') }}</h2>
            @if ($runs->isEmpty())
                <p class="px-6 py-8 text-center text-sm text-muted">{{ __('No runs yet.') }}</p>
            @else
                <div class="table-scroll mt-4 border-t border-line">
                    <table class="min-w-full text-sm">
                        <thead class="table-head"><tr><th scope="col" class="px-5 py-3 text-left">{{ __('When') }}</th><th scope="col" class="px-5 py-3 text-left">{{ __('Kind') }}</th><th scope="col" class="px-5 py-3 text-left">{{ __('Result') }}</th><th scope="col" class="px-5 py-3 text-left">{{ __('Message') }}</th></tr></thead>
                        <tbody>
                            @foreach ($runs as $run)
                                <tr class="table-row"><td class="px-5 py-3 text-muted">{{ $run->started_at?->format('Y-m-d H:i') }}</td><td class="px-5 py-3 text-ink">{{ $run->kind }}</td><td class="px-5 py-3 text-ink">{{ $run->status }}@if ($run->verification) · {{ $run->verification }}@endif</td><td class="px-5 py-3 text-muted">{{ $run->error ?? $run->message }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
