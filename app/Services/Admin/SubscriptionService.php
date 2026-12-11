<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Access\PlanLimits;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function __construct(private AuditLogger $audit, private PlanLimits $limits) {}

    /**
     * Accounts whose CURRENT usage exceeds the given limits (so the administrator can confirm before saving).
     *
     * @param  array<string, int|null>  $limits
     * @return list<array{user: User, reasons: list<string>}>
     */
    public function accountsOverLimits(SubscriptionPlan $plan, array $limits): array
    {
        $users = User::query()->whereIn('id', $this->accountIdsOnPlan($plan))->get();
        $result = [];
        foreach ($users as $user) {
            $reasons = [];
            $maxProjects = $limits[PlanLimits::PROJECTS] ?? null;
            $owned = $user->ownedProjects()->count();
            if ($maxProjects !== null && $owned > $maxProjects) {
                $reasons[] = "owns $owned projects (new limit $maxProjects)";
            }
            $maxMembers = $limits[PlanLimits::TEAM_MEMBERS] ?? null;
            if ($maxMembers !== null) {
                foreach ($user->ownedProjects as $project) {
                    $size = $this->limits->teamSize($project);
                    if ($size > $maxMembers) {
                        $reasons[] = "project \"{$project->name}\" has $size team members/invitations (new limit $maxMembers)";
                    }
                }
            }
            if ($reasons) {
                $result[] = ['user' => $user, 'reasons' => $reasons];
            }
        }

        return $result;
    }

    /** @param  array{name: string, description?: string|null, limits: array<string, int|null>}  $data */
    public function createPlan(array $data, User $actor): SubscriptionPlan
    {
        $plan = SubscriptionPlan::create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
            'description' => $data['description'] ?? null,
            'limits' => $this->normalizeLimits($data['limits']),
            'is_active' => true,
        ]);
        $this->audit->log('subscription_plan.created', null, [], ['name' => $plan->name, 'limits' => $plan->limits], ['plan_id' => $plan->id], $plan, $actor);

        return $plan;
    }

    /** @param  array{name: string, description?: string|null, limits: array<string, int|null>}  $data */
    public function updatePlan(SubscriptionPlan $plan, array $data, User $actor): SubscriptionPlan
    {
        $before = ['name' => $plan->name, 'description' => $plan->description, 'limits' => $plan->limits];
        $plan->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'limits' => $this->normalizeLimits($data['limits'])])->save();
        $this->audit->log('subscription_plan.updated', null, $before, ['name' => $plan->name, 'description' => $plan->description, 'limits' => $plan->limits], ['plan_id' => $plan->id], $plan, $actor);

        return $plan;
    }

    public function deactivatePlan(SubscriptionPlan $plan, User $actor): void
    {
        if ($this->accountIdsOnPlan($plan)->isNotEmpty() || $plan->slug === 'free') {
            throw ValidationException::withMessages(['plan' => $plan->slug === 'free'
                ? 'The free plan is the default for accounts without a subscription and cannot be deactivated.'
                : 'This plan is used by '.$this->accountIdsOnPlan($plan)->count().' account(s). Move them to another plan first.']);
        }
        $plan->forceFill(['is_active' => false])->save();
        $this->audit->log('subscription_plan.deactivated', null, ['is_active' => true], ['is_active' => false], ['plan_id' => $plan->id], $plan, $actor);
    }

    /** Assigns a plan to an account (an Account Owner). $immediately=false schedules it for the end of the current period. */
    public function assign(User $account, SubscriptionPlan $plan, bool $immediately, User $actor): Subscription
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => 'This plan is not active.']);
        }

        return DB::transaction(function () use ($account, $plan, $immediately, $actor) {
            $subscription = Subscription::query()->where('user_id', $account->id)->lockForUpdate()->first();
            $days = (int) config('seo.admin.subscription_period_days', 30);

            if ($subscription === null) {
                $currentPlan = $this->limits->planFor($account);
                $subscription = Subscription::create([
                    'user_id' => $account->id,
                    'plan_id' => $immediately || $currentPlan === null ? $plan->id : $currentPlan->id,
                    'current_period_end' => Clock::now()->addDays($days),
                    'assigned_by' => $actor->id,
                ]);
                if (! $immediately && $currentPlan !== null) {
                    $subscription->forceFill(['pending_plan_id' => $plan->id, 'pending_effective_at' => $subscription->current_period_end])->save();
                }
                $event = 'subscription.assigned';
                $before = ['plan' => $currentPlan?->slug];
            } else {
                $event = 'subscription.changed';
                $before = ['plan' => $subscription->plan->slug, 'pending_plan' => $subscription->pendingPlan?->slug];
                if ($immediately) {
                    $subscription->forceFill([
                        'plan_id' => $plan->id, 'pending_plan_id' => null, 'pending_effective_at' => null,
                        'current_period_end' => Clock::now()->addDays($days), 'assigned_by' => $actor->id,
                    ])->save();
                } else {
                    $subscription->forceFill([
                        'pending_plan_id' => $plan->id,
                        'pending_effective_at' => $subscription->current_period_end ?? Clock::now()->addDays($days),
                        'assigned_by' => $actor->id,
                    ])->save();
                }
            }

            $after = ['plan' => $subscription->fresh()->plan->slug, 'pending_plan' => $subscription->fresh()->pendingPlan?->slug];
            $this->audit->log($event, null, $before, $after, ['account_id' => $account->id, 'immediately' => $immediately], $subscription, $actor);

            return $subscription->fresh();
        });
    }

    /** Applies scheduled changes that are due (command subscriptions:apply-pending). Returns how many were applied. */
    public function applyPending(): int
    {
        $applied = 0;
        Subscription::query()->whereNotNull('pending_plan_id')->where('pending_effective_at', '<=', Clock::now())->get()
            ->each(function (Subscription $subscription) use (&$applied) {
                $from = $subscription->plan->slug;
                $to = $subscription->pendingPlan?->slug;
                if ($to === null) {
                    return;
                }
                $subscription->forceFill([
                    'plan_id' => $subscription->pending_plan_id, 'pending_plan_id' => null, 'pending_effective_at' => null,
                    'current_period_end' => Clock::now()->addDays((int) config('seo.admin.subscription_period_days', 30)),
                ])->save();
                $this->audit->log('subscription.changed', null, ['plan' => $from], ['plan' => $to], ['account_id' => $subscription->user_id, 'scheduled' => true], $subscription);
                $applied++;
            });

        return $applied;
    }

    /** @return Collection<int, int> */
    private function accountIdsOnPlan(SubscriptionPlan $plan): Collection
    {
        $ids = Subscription::query()->where('plan_id', $plan->id)->pluck('user_id');
        if ($plan->slug === 'free') {
            // Accounts that own a project but have no subscription row are on the free plan.
            $withRow = Subscription::query()->pluck('user_id');
            $ids = $ids->merge(User::query()->whereHas('ownedProjects')->whereNotIn('id', $withRow)->pluck('id'));
        }

        return $ids->unique()->values();
    }

    /**
     * @param  array<string, int|null>  $limits
     * @return array<string, int|null>
     */
    private function normalizeLimits(array $limits): array
    {
        $out = [];
        foreach (SubscriptionPlan::LIMIT_KEYS as $key) {
            $v = $limits[$key] ?? null;
            $out[$key] = $v === null ? null : (int) $v;
        }

        return $out;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plan';
        $slug = $base;
        for ($i = 2; SubscriptionPlan::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
