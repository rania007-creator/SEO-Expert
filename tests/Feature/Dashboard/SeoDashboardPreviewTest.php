<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 12 static frontend preview (SEO dashboard): the page renders sample data for members and is not reachable otherwise. */
class SeoDashboardPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_preview_with_sample_data_notice(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}/seo-dashboard")
            ->assertOk()
            ->assertSee('Static preview: sample data, not your real numbers')
            ->assertSee('seoDashboard', false)
            ->assertSee('SEO Health Score')
            ->assertSee('example-shop.com');
    }

    public function test_sidebar_links_to_the_dashboard_and_reports(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/keywords")
            ->assertOk()
            ->assertSee("/projects/{$project->id}/seo-dashboard", false)->assertSee('SEO Dashboard')
            ->assertSee("/projects/{$project->id}/reports", false)->assertSee('Reports');
    }

    public function test_existing_dashboard_route_is_unchanged(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get('/dashboard')->assertOk()->assertDontSee('Static preview: sample data, not your real numbers');
    }

    public function test_non_member_and_guest_cannot_open_it(): void
    {
        $project = $this->createProject();

        $this->actingAs(User::factory()->create())->get("/projects/{$project->id}/seo-dashboard")->assertNotFound();
        auth()->logout();
        $this->get("/projects/{$project->id}/seo-dashboard")->assertRedirect('/login');
    }

    public function test_entry_page_redirects_a_member_with_one_project(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get('/seo-dashboard')->assertRedirect("/projects/{$project->id}/seo-dashboard");
    }

    public function test_entry_page_shows_an_empty_state_without_projects(): void
    {
        $this->actingAs(User::factory()->create())->get('/seo-dashboard')->assertOk()->assertSee('You don&#039;t have access to any projects yet.', false);
    }

    public function test_preview_is_read_only(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/seo-dashboard")->assertStatus(405);
    }

    public function test_sample_data_file_has_the_documented_shape(): void
    {
        $sd = require resource_path('views/seo-dashboard/mock.php');

        foreach (['project', 'meta', 'health', 'daily', 'issues', 'keywords', 'activity', 'summary', 'next_steps'] as $key) {
            $this->assertArrayHasKey($key, $sd);
        }
        $this->assertCount(180, $sd['daily']); // 90 days shown + 90 days for the previous-period comparison
        foreach (['date', 'clicks', 'impressions', 'ctr', 'position', 'users', 'sessions'] as $key) {
            $this->assertArrayHasKey($key, $sd['daily'][0]);
        }
        $this->assertSame(['technical', 'on_page', 'content', 'performance', 'authority'], array_column($sd['health']['groups'], 'key'));
        $this->assertContains(false, array_column($sd['health']['groups'], 'available')); // the "not available" state is demonstrated
        $this->assertSame(4 + 23 + 41, $sd['issues']['critical'] + $sd['issues']['important'] + $sd['issues']['opportunity']);
        $this->assertGreaterThanOrEqual($sd['keywords']['top3'], $sd['keywords']['top10']);
        $this->assertGreaterThanOrEqual($sd['keywords']['top10'], $sd['keywords']['top20']);
        $this->assertGreaterThanOrEqual($sd['keywords']['top20'], $sd['keywords']['ranking']);
    }
}
