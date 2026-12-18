<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Crawl;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use App\Services\Crawler\CrawlStarter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** A1.8 / A1.9 / FR-49 / decision C5. */
class AdminSubscriptionsTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function limitsPayload(array $over = []): array
    {
        return array_merge(['name' => 'Gold', 'description' => 'Top', 'limit_projects' => 2, 'limit_pages_per_crawl' => 100, 'limit_team_members' => 3], $over);
    }

    public function test_create_edit_and_deactivate_a_plan_with_audit(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post('/admin/subscriptions/plans', $this->limitsPayload(['limit_team_members' => '']))->assertRedirect();
        $plan = SubscriptionPlan::where('name', 'Gold')->sole();
        $this->assertEquals(['projects' => 2, 'pages_per_crawl' => 100, 'team_members' => null], $plan->limits);
        $this->assertSame(1, AuditLog::where('event', 'subscription_plan.created')->count());

        $this->patch("/admin/subscriptions/plans/{$plan->id}", $this->limitsPayload(['name' => 'Gold Plus', 'limit_projects' => 5]))->assertRedirect();
        $row = AuditLog::where('event', 'subscription_plan.updated')->sole();
        $this->assertSame(2, $row->old_values['limits']['projects']);
        $this->assertSame(5, $row->new_values['limits']['projects']);

        $this->post("/admin/subscriptions/plans/{$plan->id}/deactivate")->assertRedirect();
        $this->assertFalse($plan->fresh()->is_active);
        $this->assertSame(1, AuditLog::where('event', 'subscription_plan.deactivated')->count());
    }

    public function test_plan_validation_rejects_non_positive_and_duplicate_values_and_mass_assignment_is_ignored(): void
    {
        SubscriptionPlan::factory()->create(['name' => 'Taken']);
        $this->actingAs($this->superAdmin());

        foreach ([['limit_projects' => 0], ['limit_projects' => -1], ['limit_projects' => 'abc'], ['limit_pages_per_crawl' => 1.5], ['name' => 'Taken'], ['name' => '']] as $bad) {
            $this->post('/admin/subscriptions/plans', $this->limitsPayload($bad))->assertSessionHasErrors();
        }
        $this->post('/admin/subscriptions/plans', $this->limitsPayload(['is_active' => false, 'slug' => 'hacked', 'limits' => ['projects' => 999]]))->assertRedirect();
        $plan = SubscriptionPlan::where('name', 'Gold')->sole();
        $this->assertTrue($plan->is_active);
        $this->assertNotSame('hacked', $plan->slug);
        $this->assertSame(2, $plan->limits['projects']);
    }

    public function test_a_plan_in_use_cannot_be_deactivated(): void
    {
        $plan = SubscriptionPlan::factory()->create();
        Subscription::factory()->create(['plan_id' => $plan->id]);

        $this->actingAs($this->superAdmin())->post("/admin/subscriptions/plans/{$plan->id}/deactivate")->assertSessionHasErrors('plan');
        $this->assertTrue($plan->fresh()->is_active);
    }

    public function test_lowering_limits_below_usage_needs_confirmation_and_names_the_accounts(): void
    {
        $plan = SubscriptionPlan::factory()->withLimits(['projects' => 10])->create(['name' => 'Big']);
        $owner = User::factory()->create(['name' => 'Heavy User']);
        Subscription::factory()->create(['user_id' => $owner->id, 'plan_id' => $plan->id]);
        Project::factory()->ownedBy($owner)->count(3)->create();
        $this->actingAs($this->superAdmin());

        $this->patch("/admin/subscriptions/plans/{$plan->id}", $this->limitsPayload(['name' => 'Big', 'limit_projects' => 1]))->assertSessionHas('impact');
        $this->assertSame(10, $plan->fresh()->limits['projects'], 'not saved without confirmation');
        $this->get('/admin/subscriptions')->assertSee('Heavy User');

        $this->patch("/admin/subscriptions/plans/{$plan->id}", $this->limitsPayload(['name' => 'Big', 'limit_projects' => 1, 'confirm_impact' => 1]))->assertRedirect();
        $this->assertSame(1, $plan->fresh()->limits['projects']);
        $this->assertSame(3, $owner->ownedProjects()->count(), 'existing data is never deleted');
    }

    public function test_assign_plan_now_and_next_period_and_same_plan_twice(): void
    {
        $admin = $this->superAdmin();
        $owner = User::factory()->create();
        $a = SubscriptionPlan::factory()->create();
        $b = SubscriptionPlan::factory()->create();
        $this->actingAs($admin);

        $this->post('/admin/subscriptions/assign', ['user_id' => $owner->id, 'plan_id' => $a->id, 'when' => 'now'])->assertRedirect();
        $sub = Subscription::where('user_id', $owner->id)->sole();
        $this->assertSame($a->id, $sub->plan_id);
        $this->assertSame(1, AuditLog::where('event', 'subscription.assigned')->count());

        $this->post('/admin/subscriptions/assign', ['user_id' => $owner->id, 'plan_id' => $a->id, 'when' => 'now'])->assertRedirect();
        $this->assertSame(1, Subscription::where('user_id', $owner->id)->count(), 'assigning the same plan twice keeps one row');

        $this->post('/admin/subscriptions/assign', ['user_id' => $owner->id, 'plan_id' => $b->id, 'when' => 'next_period'])->assertRedirect();
        $sub->refresh();
        $this->assertSame($a->id, $sub->plan_id, 'still on the old plan');
        $this->assertSame($b->id, $sub->pending_plan_id);
        $row = AuditLog::where('event', 'subscription.changed')->latest('id')->first();
        $this->assertSame($b->slug, $row->new_values['pending_plan']);

        $this->post('/admin/subscriptions/assign', ['user_id' => $owner->id, 'plan_id' => 999999, 'when' => 'now'])->assertSessionHasErrors('plan_id');
        $this->post('/admin/subscriptions/assign', ['user_id' => $owner->id, 'plan_id' => $a->id, 'when' => 'whenever'])->assertSessionHasErrors('when');
    }

    public function test_an_inactive_plan_cannot_be_assigned(): void
    {
        $plan = SubscriptionPlan::factory()->inactive()->create();
        $owner = User::factory()->create();

        $this->actingAs($this->superAdmin())->post('/admin/subscriptions/assign', ['user_id' => $owner->id, 'plan_id' => $plan->id, 'when' => 'now'])->assertSessionHasErrors('plan_id');
        $this->assertSame(0, Subscription::count());
    }

    public function test_apply_pending_command_applies_only_due_changes(): void
    {
        $old = SubscriptionPlan::factory()->create();
        $new = SubscriptionPlan::factory()->create();
        $due = Subscription::factory()->pendingChange($new, now()->subMinute())->create(['plan_id' => $old->id]);
        $later = Subscription::factory()->pendingChange($new, now()->addDays(5))->create(['plan_id' => $old->id]);

        $this->artisan('subscriptions:apply-pending')->assertSuccessful();

        $this->assertSame($new->id, $due->fresh()->plan_id);
        $this->assertNull($due->fresh()->pending_plan_id);
        $this->assertSame($old->id, $later->fresh()->plan_id);
        $this->assertSame(1, AuditLog::where('event', 'subscription.changed')->where('meta->scheduled', true)->count());
    }

    public function test_apply_pending_is_scheduled_without_overlap_on_one_server(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'subscriptions:apply-pending'));
        $this->assertNotNull($event);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    public function test_project_creation_is_blocked_at_the_plan_limit_with_a_message(): void
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::factory()->withLimits(['projects' => 1])->create(['name' => 'Tiny']);
        Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $plan->id]);
        Project::factory()->ownedBy($user)->create();
        $this->actingAs($user);

        $this->get('/projects/create')->assertRedirect('/projects')->assertSessionHas('error');
        $this->post('/projects', ['name' => 'Second', 'website' => 'second-site.com', 'business_type' => 'blog'])
            ->assertRedirect('/projects')->assertSessionHas('error', fn ($m) => str_contains($m, 'Tiny plan allows 1 project'));
        $this->assertSame(1, Project::count());
    }

    public function test_invitation_is_blocked_at_the_team_limit(): void
    {
        Mail::fake();
        $project = $this->createProject();
        $plan = SubscriptionPlan::factory()->withLimits(['team_members' => 2])->create(['name' => 'Duo']);
        Subscription::factory()->create(['user_id' => $project->owner_id, 'plan_id' => $plan->id]);
        $this->actingAs($project->owner);

        $this->post("/projects/{$project->id}/team/invitations", ['email' => 'one@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();
        $this->post("/projects/{$project->id}/team/invitations", ['email' => 'two@example.com', 'role' => 'viewer'])
            ->assertSessionHasErrors('email');
        $this->assertSame(1, $project->invitations()->count());
    }

    public function test_crawl_size_is_capped_by_the_plan(): void
    {
        Queue::fake();
        $project = $this->createProject();
        $plan = SubscriptionPlan::factory()->withLimits(['pages_per_crawl' => 25])->create();
        Subscription::factory()->create(['user_id' => $project->owner_id, 'plan_id' => $plan->id]);
        $this->actingAs($project->owner);

        $this->assertSame(25, app(CrawlStarter::class)->pageCap($project));
        $this->post("/projects/{$project->id}/crawls", ['max_pages' => 26, 'max_depth' => 2])->assertSessionHasErrors('max_pages');
        $this->post("/projects/{$project->id}/crawls", ['max_pages' => 25, 'max_depth' => 2])->assertSessionHasNoErrors();
        $this->assertSame(25, Crawl::latest('id')->first()->config_snapshot['max_pages']);
    }

    public function test_accounts_over_limits_helper_lists_reasons(): void
    {
        $plan = SubscriptionPlan::factory()->create();
        $owner = User::factory()->create();
        Subscription::factory()->create(['user_id' => $owner->id, 'plan_id' => $plan->id]);
        Project::factory()->ownedBy($owner)->count(2)->create();

        $affected = app(SubscriptionService::class)->accountsOverLimits($plan, ['projects' => 1, 'team_members' => null]);
        $this->assertCount(1, $affected);
        $this->assertStringContainsString('owns 2 projects', $affected[0]['reasons'][0]);
    }

    public function test_the_free_plan_cannot_be_deactivated(): void
    {
        $free = SubscriptionPlan::factory()->create(['slug' => 'free', 'name' => 'Free']);

        $this->actingAs($this->superAdmin())->post("/admin/subscriptions/plans/{$free->id}/deactivate")->assertSessionHasErrors('plan');
    }
}
