<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 12 static frontend preview (Reports): the page renders sample data for members and is not reachable otherwise. */
class ReportsPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_preview_with_sample_data_notice(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}/reports")
            ->assertOk()
            ->assertSee('Static preview: sample data, no real report is created')
            ->assertSee('reportsPage', false)
            ->assertSee('Report details')
            ->assertSee('example-shop.com');
    }

    public function test_non_member_and_guest_cannot_open_it(): void
    {
        $project = $this->createProject();

        $this->actingAs(User::factory()->create())->get("/projects/{$project->id}/reports")->assertNotFound();
        auth()->logout();
        $this->get("/projects/{$project->id}/reports")->assertRedirect('/login');
    }

    public function test_entry_page_redirects_a_member_with_one_project(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get('/reports')->assertRedirect("/projects/{$project->id}/reports");
    }

    public function test_entry_page_shows_an_empty_state_without_projects(): void
    {
        $this->actingAs(User::factory()->create())->get('/reports')->assertOk()->assertSee('You don&#039;t have access to any projects yet.', false);
    }

    public function test_preview_is_read_only(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/reports")->assertStatus(405);
        $this->actingAs($project->owner)->delete("/projects/{$project->id}/reports/1")->assertStatus(404);
    }

    public function test_sample_data_file_has_the_documented_shape(): void
    {
        $rp = require resource_path('views/reports/mock.php');

        foreach (['project', 'meta', 'sections', 'statuses', 'members', 'facts', 'reports', 'schedules', 'branding'] as $key) {
            $this->assertArrayHasKey($key, $rp);
        }
        $sectionKeys = array_column($rp['sections'], 'key');
        $this->assertSame($sectionKeys, array_unique($sectionKeys));
        $this->assertCount(11, $sectionKeys); // every section named in the requirements
        $ids = array_column($rp['reports'], 'id');
        $this->assertSame($ids, array_unique($ids));
        foreach ($rp['reports'] as $r) {
            $this->assertArrayHasKey($r['status'], $rp['statuses']);
            $this->assertSame([], array_diff($r['sections'], $sectionKeys));
            $this->assertLessThanOrEqual($r['period_end'], $r['period_start']);
            $this->assertSame($r['status'] === 'failed', $r['error'] !== null);
        }
        $this->assertSame(array_keys($rp['statuses']), array_values(array_unique(array_merge(array_keys($rp['statuses']), array_column($rp['reports'], 'status')))));
        $this->assertContains('failed', array_column($rp['reports'], 'status'));
        $this->assertTrue($rp['branding']['show_credit']); // branding stays visible until the plan flag exists
        $this->assertFalse($rp['branding']['can_hide_credit']);
    }
}
