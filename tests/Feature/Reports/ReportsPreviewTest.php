<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Role;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/**
 * Module 12 Reports page (formerly the static frontend preview): it renders the project's own reports for members and is not reachable otherwise.
 * Module 12 replaced only the sample-data assertions (first test) and, in the read-only test, the POST that used to be 405: the endpoint now
 * exists (report generation), so the test checks that an invalid request or a viewer creates nothing. The other checks are unchanged.
 */
class ReportsPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_reports_page_with_the_project_real_data(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $response = $this->actingAs($viewer)->get("/projects/{$project->id}/reports")
            ->assertOk()
            ->assertDontSee('Static preview: sample data, no real report is created')
            ->assertSee('reportsPage', false)
            ->assertSee('Report details')
            ->assertSee($project->domain)
            ->assertDontSee('example-shop.com');
        $rp = $response->viewData('rp');
        $this->assertSame([], $rp['reports']); // no invented reports
        $this->assertSame([], $rp['schedules']);
        $this->assertCount(11, $rp['sections']);
        $this->assertFalse($rp['can_manage']);
        $this->assertTrue($rp['branding']['show_credit']);
        $this->assertContains($viewer->id, array_column($rp['members'], 'id'));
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

        $viewer = $this->userWithRole($project, Role::Viewer);
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/reports")->assertStatus(422);
        $this->actingAs($viewer)->postJson("/projects/{$project->id}/reports", ['title' => 'x'])->assertForbidden();
        $this->actingAs($project->owner)->delete("/projects/{$project->id}/reports/1")->assertStatus(404);
        $this->assertSame(0, Report::query()->count());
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
