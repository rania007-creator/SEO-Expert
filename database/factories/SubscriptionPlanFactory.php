<?php

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SubscriptionPlan> */
class SubscriptionPlanFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(),
            'limits' => ['projects' => 3, 'pages_per_crawl' => 500, 'team_members' => 3],
            'is_active' => true,
        ];
    }

    /** @param  array{projects?: int|null, pages_per_crawl?: int|null, team_members?: int|null}  $limits */
    public function withLimits(array $limits): static
    {
        return $this->state(fn () => ['limits' => $limits + ['projects' => null, 'pages_per_crawl' => null, 'team_members' => null]]);
    }

    public function unlimited(): static
    {
        return $this->withLimits([]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
