{{-- Module 10: approved and applied actions with their latest website change. Approving and running stays in the Action Center. --}}
<x-app-layout>
    <x-slot name="header"><x-page-header :title="$project->name.' — '.__('Website changes')" :subtitle="$project->domain" icon="globe" /></x-slot>

    <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        @include('website._tabs')

        @if (! $integration)
            <x-crawls.panel tone="warning" icon="link" :title="__('No website connected')" :subtitle="__('Approved actions wait until the owner connects the website on the Connection tab.')" />
        @endif

        <section class="card overflow-hidden" aria-labelledby="changes-title">
            <h2 id="changes-title" class="px-6 pt-6 text-lg font-bold text-ink">{{ __('Approved and applied changes') }}</h2>
            <p class="px-6 pt-1 text-sm text-muted">{{ __('Open a change for the exact before and after, the preview and the rollback.') }}</p>
            @if ($actions->isEmpty())
                <p class="px-6 py-10 text-center text-sm text-muted">{{ __('No approved changes yet. Approve actions in the Action Center.') }}</p>
            @else
                <div class="table-scroll mt-4 border-t border-line">
                    <table class="min-w-full text-sm">
                        <thead class="table-head"><tr>
                            <th scope="col" class="px-5 py-3 text-left">{{ __('Change') }}</th><th scope="col" class="px-5 py-3 text-left">{{ __('Status') }}</th>
                            <th scope="col" class="px-5 py-3 text-left">{{ __('On the website') }}</th><th scope="col" class="px-5 py-3"><span class="sr-only">{{ __('Open') }}</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($actions as $a)
                                @php $log = $latest->get($a->id); @endphp
                                <tr class="table-row align-top">
                                    <td class="px-5 py-3"><p class="font-semibold text-ink">{{ $a->title }}</p><p class="break-all text-xs text-muted">{{ $a->type->label() }} · {{ $a->target_ref }}</p></td>
                                    <td class="px-5 py-3"><x-badge :color="['completed' => 'success', 'failed' => 'danger', 'executing' => 'info'][$a->status->value] ?? 'neutral'">{{ $a->status->label() }}</x-badge>@if ($a->rolled_back_at)<x-badge color="warning" class="ml-1">{{ __('Rolled back') }}</x-badge>@endif</td>
                                    <td class="px-5 py-3 text-muted">
                                        @if ($log){{ \App\Http\Controllers\Execution\WebsiteChangesController::statusText($log->status) }} · {{ $log->created_at?->diffForHumans() }}
                                        @elseif ($reasons[$a->id] ?? null){{ $reasons[$a->id] }}
                                        @else{{ __('Not sent yet') }}@endif
                                    </td>
                                    <td class="px-5 py-3 text-right"><a href="{{ route('website.changes.show', [$project, $a->id]) }}" class="font-semibold text-action hover:underline">{{ __('Open') }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-4">{{ $actions->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
