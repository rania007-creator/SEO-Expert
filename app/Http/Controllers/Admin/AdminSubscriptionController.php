<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminSubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function index(Request $request): View
    {
        $accounts = User::query()->whereHas('ownedProjects')->orWhereHas('subscription')
            ->with(['subscription.plan', 'subscription.pendingPlan'])->withCount('ownedProjects')
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.subscriptions', [
            'plans' => SubscriptionPlan::query()->withCount('subscriptions')->orderBy('id')->get(),
            'accounts' => $accounts,
            'freePlan' => SubscriptionPlan::query()->where('slug', 'free')->first(),
            'activePlans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $this->validatedPlan($request);
        $this->subscriptions->createPlan($data, $request->user());

        return back()->with('success', 'Plan created.');
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $data = $this->validatedPlan($request, $plan);

        $affected = $this->subscriptions->accountsOverLimits($plan, $data['limits']);
        if ($affected !== [] && ! $request->boolean('confirm_impact')) {
            return back()->withInput()->with('impact', [
                'plan_id' => $plan->id,
                'accounts' => collect($affected)->map(fn ($a) => ['name' => $a['user']->name, 'email' => $a['user']->email, 'reasons' => $a['reasons']])->all(),
            ]);
        }

        $this->subscriptions->updatePlan($plan, $data, $request->user());

        return back()->with('success', 'Plan updated. Existing data is kept; creating more is blocked above the new limits.');
    }

    public function deactivatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $this->subscriptions->deactivatePlan($plan, $request->user());

        return back()->with('success', 'Plan deactivated.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'when' => ['required', 'in:now,next_period'],
        ]);
        $account = User::query()->findOrFail($data['user_id']);
        $plan = SubscriptionPlan::query()->findOrFail($data['plan_id']);

        if ($data['when'] === 'now') {
            $affected = $this->subscriptions->accountsOverLimits($plan, $plan->limits);
            $mine = collect($affected)->first(fn ($a) => $a['user']->is($account));
            if ($mine && ! $request->boolean('confirm_impact')) {
                return back()->withInput()->with('impact', ['plan_id' => $plan->id, 'accounts' => [['name' => $account->name, 'email' => $account->email, 'reasons' => $mine['reasons']]]]);
            }
        }

        $this->subscriptions->assign($account, $plan, $data['when'] === 'now', $request->user());

        return back()->with('success', $data['when'] === 'now' ? 'Plan assigned.' : 'Plan change scheduled for the next period.');
    }

    /** @return array{name: string, description: string|null, limits: array<string, int|null>} */
    private function validatedPlan(Request $request, ?SubscriptionPlan $plan = null): array
    {
        $rules = ['name' => ['required', 'string', 'max:80', Rule::unique('subscription_plans', 'name')->ignore($plan?->id)], 'description' => ['nullable', 'string', 'max:500']];
        foreach (SubscriptionPlan::LIMIT_KEYS as $key) {
            // Positive whole numbers only; an empty field means unlimited.
            $rules["limit_$key"] = ['nullable', 'integer', 'min:1', 'max:1000000'];
        }
        $data = $request->validate($rules);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'limits' => collect(SubscriptionPlan::LIMIT_KEYS)->mapWithKeys(fn ($k) => [$k => isset($data["limit_$k"]) ? (int) $data["limit_$k"] : null])->all(),
        ];
    }
}
