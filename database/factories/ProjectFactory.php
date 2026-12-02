<?php

namespace Database\Factories;

use App\Enums\BusinessType;
use App\Enums\Role;
use App\Enums\VerificationMethod;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        $domain = fake()->unique()->domainName();

        return [
            'owner_id' => User::factory(),
            'name' => fake()->company(),
            'domain' => $domain,
            'base_url' => 'https://'.$domain,
            'business_type' => BusinessType::Business,
            'industry' => fake()->word(),
            'country' => 'US',
            'language' => 'en',
            'verification_token' => Str::random(40),
            'status' => 'active',
        ];
    }

    /** Creates the owner membership row alongside the project. */
    public function configure(): static
    {
        return $this->afterCreating(function (Project $project) {
            ProjectUser::firstOrCreate(
                ['project_id' => $project->id, 'user_id' => $project->owner_id],
                ['role' => Role::Owner->value],
            );
        });
    }

    public function verified(): static
    {
        return $this->state(fn () => [
            'verified_at' => now(),
            'verification_method' => VerificationMethod::MetaTag,
        ]);
    }

    public function ownedBy(User $user): static
    {
        return $this->state(fn () => ['owner_id' => $user->id]);
    }
}
