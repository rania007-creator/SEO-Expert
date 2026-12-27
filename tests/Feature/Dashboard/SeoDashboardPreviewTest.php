<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/**
 * Module 12 SEO dashboard page (formerly the static frontend preview): it renders the project's own data for members and is not reachable otherwise.
 * Module 12 replaced only the sample-data assertions of the first test (the page now shows real data); the other checks are unchanged.
 */
class SeoDashboardPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_dashboard_with_the_project_real_data(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $response = $this->actingAs($viewer)->get("/projects/{$project->id}/seo-dashboard")
            ->assertOk()
            ->assertDontSee('Static preview: sample data, not your real numbers')
            ->assertSee('seoDashboard', false)
            ->assertSee('SEO Health Score')
            ->assertSee($project->domain)
            ->assertDontSee('example-shop.com');
        $sd = $response->viewData('sd');
        $this->assertSame($project->domain, $sd['project']['domain']);
        $this->assertSame('empty', $sd['state']); // a new project has no crawl and no Google data yet
        $this->assertNull($sd['health']['score']);
        $this->assertSame([], $sd['daily']);
        $this->assertFalse($sd['can_manage']); // a viewer cannot generate reports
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
