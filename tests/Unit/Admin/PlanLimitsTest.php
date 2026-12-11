<?php

namespace Tests\Unit\Admin;

use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Access\PlanLimits;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

class PlanLimitsTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function limits(): PlanLimits
    {
        return app(PlanLimits::class);
    }

    private function assignPlan(User $user, array $limits): SubscriptionPlan
    {
        $plan = SubscriptionPlan::factory()->withLimits($limits)->create();
        Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $plan->id]);

        return $plan;
    }

    public function test_without_any_plan_rows_nothing_is_limited(): void
    {
        $user = User::factory()->create();
        Project::factory()->ownedBy($user)->count(3)->create();

        $this->assertTrue($this->limits()->allows($user, 'projects'));
        $this->assertNull($this->limits()->pageCapFor(Project::first()));
    }

    public function test_projects_limit_at_below_and_above_the_limit(): void
    {
        $user = User::factory()->create();
        $this->assignPlan($user, ['projects' => 2]);

        $this->assertTrue($this->limits()->allows($user, 'projects'));
        Project::factory()->ownedBy($user)->create();
        $this->assertTrue($this->limits()->allows($user, 'projects'));
        Project::factory()->ownedBy($user)->create();
        $this->assertFalse($this->limits()->allows($user, 'projects'), 'at the limit');
        Project::factory()->ownedBy($user)->create();
        $this->assertFalse($this->limits()->allows($user, 'projects'), 'above the limit (lowered later)');
        $this->assertStringContainsString('allows 2 project', $this->limits()->denialMessage($user, 'projects'));
    }

    public function test_null_limit_means_unlimited(): void
    {
        $user = User::factory()->create();
        $this->assignPlan($user, []);
        Project::factory()->ownedBy($user)->count(5)->create();

        $this->assertTrue($this->limits()->allows($user, 'projects'));
        $this->assertNull($this->limits()->denialMessage($user, 'projects'));
    }

    public function test_account_without_subscription_uses_the_free_plan(): void
    {
        $this->seed(PlanSeeder::class);
        $user = User::factory()->create();

        $this->assertSame('free', $this->limits()->planFor($user)->slug);
        $this->assertTrue($this->limits()->allows($user, 'projects'));
        Project::factory()->ownedBy($user)->create();
        $this->assertFalse($this->limits()->allows($user, 'projects'), 'free plan = 1 project');
    }

    public function test_team_limit_counts_members_and_pending_invitations_of_the_project(): void
    {
        $project = $this->createProject();
        $this->assignPlan($project->owner, ['team_members' => 3]);

        $this->assertTrue($this->limits()->allowsAnotherMember($project)); // owner = 1 of 3
        ProjectInvitation::create(['project_id' => $project->id, 'email' => 'a@example.com', 'role' => 'viewer', 'token_hash' => ProjectInvitation::hashToken('t'), 'expires_at' => now()->addDays(3), 'invited_by' => $project->owner_id]);
        $this->assertTrue($this->limits()->allowsAnotherMember($project)); // 2 of 3
        $this->userWithRole($project, Role::Viewer);
        $this->assertFalse($this->limits()->allowsAnotherMember($project)); // 3 of 3
        $this->assertTrue($this->limits()->allowsAnotherMember($project, 'a@example.com'), 're-inviting the same pending address replaces it');
    }

    public function test_other_resources_keep_returning_true(): void
    {
        $user = User::factory()->create();
        $this->assignPlan($user, ['projects' => 0 + 1]);
        foreach (['ai_requests', 'competitors', 'recommendations', 'white_label'] as $resource) {
            $this->assertTrue($this->limits()->allows($user, $resource));
        }
    }
}
