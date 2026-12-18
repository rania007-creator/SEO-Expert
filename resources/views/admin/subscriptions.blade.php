@php
    $limitLabels = ['projects' => 'Projects', 'pages_per_crawl' => 'Pages per crawl', 'team_members' => 'Team members'];
    $impact = session('impact');
    $tones = ['info', 'success', 'warning', 'danger', 'neutral'];
@endphp
<x-admin-layout>
    <x-slot name="header"><x-page-header :title="__('Subscriptions')" :subtitle="__('Plans and the plan of each account. No payments are processed.')" icon="table">
        <button type="button" class="btn-primary" @click="$dispatch('open-modal', 'plan-create')"><x-icon name="plus" class="h-4 w-4" />{{ __('Create plan') }}</button>
    </x-page-header></x-slot>
    <div class="mx-auto max-w-7xl space-y-8 px-4 py-6 sm:px-6 lg:px-8">
        @if ($impact)
            <div class="alert" style="--badge-color: var(--color-warning)" role="alert">
                <p class="font-semibold text-ink">{{ __('These accounts already use more than the new limits allow. Their data is kept; creating more will be blocked.') }}</p>
                <ul class="mt-2 list-disc pl-5 text-sm text-ink">@foreach ($impact['accounts'] as $a)<li>{{ $a['name'] }} ({{ $a['email'] }}): {{ implode('; ', $a['reasons']) }}</li>@endforeach</ul>
                <p class="mt-2 text-sm text-muted">{{ __('Tick "Confirm" in the plan form and save again to continue.') }}</p>
            </div>
        @endif
        @error('plan')<div class="alert" style="--badge-color: var(--color-danger)" role="alert">{{ $message }}</div>@enderror

        <section aria-labelledby="plans-h">
            <h2 id="plans-h" class="mb-3 text-base font-semibold text-ink">{{ __('Plans') }}</h2>
            <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($plans as $plan)
                    <article class="accent-card flex flex-col p-5 pl-7 {{ $plan->is_active ? '' : 'opacity-70' }}" style="--tone: var(--color-{{ $plan->is_active ? $tones[$loop->index % 4] : 'neutral' }})">
                        <div class="flex items-start justify-between gap-2"><h3 class="text-lg font-bold text-ink">{{ $plan->name }}</h3><x-badge :color="$plan->is_active ? 'success' : 'neutral'">{{ $plan->is_active ? __('Active') : __('Inactive') }}</x-badge></div>
                        <p class="mt-1 min-h-[2.5rem] text-sm text-muted">{{ $plan->description ?: __('No description.') }}</p>
                        <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('Billing') }}</p>
                        <p class="text-sm text-ink">{{ __('Not billed in the application') }}</p>
                        <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('Includes') }}</p>
                        <ul class="mt-1 flex-1 space-y-1.5 text-sm text-ink">
                            @foreach ($limitLabels as $k => $label)
                                <li class="flex items-center gap-2"><x-icon name="check-circle" class="h-4 w-4 shrink-0 text-success" />@if (($plan->limits[$k] ?? null) === null){{ __('Unlimited :x', ['x' => strtolower(__($label))]) }}@else{{ __(':n :x', ['n' => number_format($plan->limits[$k]), 'x' => strtolower(__($label))]) }}@endif</li>
                            @endforeach
                        </ul>
                        <p class="mt-4 text-xs text-muted">{{ trans_choice(':n account|:n accounts', $plan->subscriptions_count, ['n' => $plan->subscriptions_count]) }}</p>
                        <div class="mt-3 flex flex-wrap gap-2 border-t border-line pt-3">
                            <button type="button" class="btn-secondary" @click="$dispatch('open-modal', 'plan-edit-{{ $plan->id }}')"><x-icon name="pencil" class="h-4 w-4" />{{ __('Edit') }}</button>
                            @if ($plan->is_active)<button type="button" class="btn-secondary" @click="{{ \App\Support\AdminUi::confirm(__('Deactivate plan'), __('Deactivate :plan? Accounts keep it; it can no longer be assigned.', ['plan' => $plan->name]), __('Confirm deactivation'), route('admin.subscriptions.plans.deactivate', $plan), true) }}">{{ __('Deactivate') }}</button>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="acc-h">
            <h2 id="acc-h" class="mb-1 text-base font-semibold text-ink">{{ __('Account plans') }}</h2>
            <p class="mb-3 text-sm text-muted">{{ __('An account without a subscription uses the Free plan.') }}</p>
            <div class="card p-5">
                <form method="POST" action="{{ route('admin.subscriptions.assign') }}" class="mb-5 grid items-end gap-3 sm:grid-cols-5">
                    @csrf
                    <div class="sm:col-span-2"><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="a-user">{{ __('Account') }}</label>
                        <select id="a-user" name="user_id" class="input" required>@foreach ($accounts as $acc)<option value="{{ $acc->id }}" @selected(old('user_id') == $acc->id)>{{ $acc->name }} ({{ $acc->email }})</option>@endforeach</select></div>
                    <div><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="a-plan">{{ __('Plan') }}</label>
                        <select id="a-plan" name="plan_id" class="input" required>@foreach ($activePlans as $p)<option value="{{ $p->id }}" @selected(old('plan_id') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                    <div><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="a-when">{{ __('Apply') }}</label>
                        <select id="a-when" name="when" class="input"><option value="now">{{ __('Immediately') }}</option><option value="next_period" @selected(old('when') === 'next_period')>{{ __('From the next period') }}</option></select></div>
                    <div class="flex items-center gap-3">@if ($impact)<label class="inline-flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="confirm_impact" value="1" class="checkbox"> {{ __('Confirm') }}</label>@endif<button class="btn-primary">{{ __('Assign') }}</button></div>
                </form>
                <div class="overflow-x-auto"><table class="min-w-full text-sm">
                    <thead class="table-head"><tr><th scope="col" class="px-4 py-3">{{ __('Account') }}</th><th scope="col" class="px-4 py-3">{{ __('Plan') }}</th><th scope="col" class="px-4 py-3">{{ __('Projects') }}</th><th scope="col" class="px-4 py-3">{{ __('Scheduled change') }}</th></tr></thead>
                    <tbody>
                        @forelse ($accounts as $acc)
                            <tr class="table-row"><td class="px-4 py-3 text-ink">{{ $acc->name }} <span class="text-muted">{{ $acc->email }}</span></td>
                                <td class="px-4 py-3 text-ink">{{ $acc->subscription?->plan?->name ?? ($freePlan?->name ?? '—') }}</td>
                                <td class="px-4 py-3 text-ink">{{ $acc->owned_projects_count }}</td>
                                <td class="px-4 py-3 text-muted">@if ($acc->subscription?->pendingPlan){{ $acc->subscription->pendingPlan->name }} — {{ $acc->subscription->pending_effective_at?->format('d-M-Y') }}@else — @endif</td></tr>
                        @empty
                            <tr class="table-row"><td colspan="4" class="px-4 py-6 text-center text-muted">{{ __('No accounts yet.') }}</td></tr>
                        @endforelse
                    </tbody></table></div>
                <div class="mt-3">{{ $accounts->links() }}</div>
            </div>
        </section>
    </div>

    {{-- Create plan --}}
    <x-admin.dialog name="plan-create" :title="__('Create plan')" :subtitle="__('Limits are positive whole numbers; leave a field empty for unlimited.')" :show="old('_form') === 'create'">
        <form id="plan-create-form" method="POST" action="{{ route('admin.subscriptions.plans.store') }}" class="grid gap-4 sm:grid-cols-3">
            @csrf <input type="hidden" name="_form" value="create">
            <div class="sm:col-span-3"><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="new-name">{{ __('Name') }}</label><input id="new-name" name="name" class="input" required maxlength="80" value="{{ old('_form') === 'create' ? old('name') : '' }}">@if (old('_form') === 'create')@error('name')<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror @endif</div>
            <div class="sm:col-span-3"><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="new-description">{{ __('Description') }}</label><input id="new-description" name="description" class="input" maxlength="500" value="{{ old('_form') === 'create' ? old('description') : '' }}"></div>
            @foreach ($limitLabels as $k => $label)
                <div><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="new-{{ $k }}">{{ __($label) }}</label><input id="new-{{ $k }}" name="limit_{{ $k }}" class="input" inputmode="numeric" placeholder="{{ __('Unlimited') }}" value="{{ old('_form') === 'create' ? old('limit_'.$k) : '' }}">@if (old('_form') === 'create')@error('limit_'.$k)<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror @endif</div>
            @endforeach
        </form>
        <x-slot name="footer"><button type="button" class="btn-secondary" @click="$dispatch('close-modal', 'plan-create')">{{ __('Cancel') }}</button><button type="submit" form="plan-create-form" class="btn-primary">{{ __('Save plan') }}</button></x-slot>
    </x-admin.dialog>

    {{-- Edit plan (one dialog per plan) --}}
    @foreach ($plans as $plan)
        @php($open = ($impact && $impact['plan_id'] === $plan->id) || (old('_form') === 'edit-'.$plan->id))
        <x-admin.dialog :name="'plan-edit-'.$plan->id" :title="__('Edit :plan', ['plan' => $plan->name])" :subtitle="__('Limits are positive whole numbers; leave a field empty for unlimited.')" :show="$open">
            <form id="plan-edit-form-{{ $plan->id }}" method="POST" action="{{ route('admin.subscriptions.plans.update', $plan) }}" class="grid gap-4 sm:grid-cols-3">
                @csrf @method('PATCH') <input type="hidden" name="_form" value="edit-{{ $plan->id }}">
                <div class="sm:col-span-3"><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="n{{ $plan->id }}">{{ __('Name') }}</label><input id="n{{ $plan->id }}" name="name" class="input" value="{{ old('_form') === 'edit-'.$plan->id ? old('name') : $plan->name }}" required maxlength="80"></div>
                <div class="sm:col-span-3"><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="d{{ $plan->id }}">{{ __('Description') }}</label><input id="d{{ $plan->id }}" name="description" class="input" value="{{ old('_form') === 'edit-'.$plan->id ? old('description') : $plan->description }}" maxlength="500"></div>
                @foreach ($limitLabels as $k => $label)
                    <div><label class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-muted" for="l{{ $plan->id }}{{ $k }}">{{ __($label) }}</label><input id="l{{ $plan->id }}{{ $k }}" name="limit_{{ $k }}" class="input" inputmode="numeric" value="{{ old('_form') === 'edit-'.$plan->id ? old('limit_'.$k) : ($plan->limits[$k] ?? '') }}" placeholder="{{ __('Unlimited') }}">@if (old('_form') === 'edit-'.$plan->id)@error('limit_'.$k)<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror @endif</div>
                @endforeach
                @if ($impact && $impact['plan_id'] === $plan->id)<label class="inline-flex items-center gap-2 text-sm text-ink sm:col-span-3"><input type="checkbox" name="confirm_impact" value="1" class="checkbox"> {{ __('Confirm: apply the new limits even though the accounts above exceed them') }}</label>@endif
            </form>
            <x-slot name="footer"><button type="button" class="btn-secondary" @click="$dispatch('close-modal', 'plan-edit-{{ $plan->id }}')">{{ __('Cancel') }}</button><button type="submit" form="plan-edit-form-{{ $plan->id }}" class="btn-primary">{{ __('Save plan') }}</button></x-slot>
        </x-admin.dialog>
    @endforeach
</x-admin-layout>
