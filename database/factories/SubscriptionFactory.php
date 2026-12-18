<?php

namespace Database\Factories;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subscription> */
class SubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plan_id' => SubscriptionPlan::factory(),
            'current_period_end' => now()->addDays(30),
        ];
    }

    public function pendingChange(SubscriptionPlan $plan, ?\DateTimeInterface $at = null): static
    {
        return $this->state(fn () => ['pending_plan_id' => $plan->id, 'pending_effective_at' => $at ?? now()->addDays(10)]);
    }
}
