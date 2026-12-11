<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Crawl;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** A1.10 / A1.11 / FR-50 / FR-51 / TC-35 / decision C1+C2. */
class AdminProjectsAndAuditTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_super_admin_sees_all_projects_viewer_is_refused(): void
    {
        $p1 = $this->createProject(attributes: ['name' => 'Alpha Shop']);
        $p2 = $this->createProject(attributes: ['name' => 'Beta Blog']);
        $viewer = $this->userWithRole($p1, Role::Viewer);

        $this->actingAs($this->superAdmin())->get('/admin/projects')->assertOk()->assertSee('Alpha Shop')->assertSee('Beta Blog');
        $this->actingAs($viewer)->get('/admin/projects')->assertForbidden();
        $this->actingAs($viewer)->get("/admin/projects/{$p2->id}")->assertForbidden();
    }

    public function test_search_filter_pagination_and_empty_state(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/admin/projects')->assertOk()->assertSee('No projects match');

        $this->createProject(attributes: ['name' => 'Findable Name', 'domain' => 'findable.example']);
        Project::factory()->count(30)->create();
        $this->get('/admin/projects?q=findable')->assertSee('Findable Name');
        $this->get('/admin/projects?verification=unverified')->assertOk();
        $this->get('/admin/projects?status=active&from=2000-01-01&to=2100-01-01&owner=zzz')->assertOk()->assertSee('No projects match');
        $this->assertSame(25, $this->get('/admin/projects')->viewData('projects')->count());
        $this->get('/admin/projects?from=not-a-date&status=hacked')->assertOk();
    }

    public function test_project_list_has_a_bounded_query_count(): void
    {
        Project::factory()->count(25)->create();
        $this->actingAs($this->superAdmin());
        \DB::enableQueryLog();
        $this->get('/admin/projects')->assertOk();
        $this->assertLessThan(15, count(\DB::getQueryLog()));
    }

    public function test_summary_shows_only_the_allowed_fields_and_writes_an_audit_row(): void
    {
        $project = $this->createProject(attributes: ['name' => 'Summary Co']);
        Crawl::factory()->create(['project_id' => $project->id, 'pages_crawled' => 42]);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get("/admin/projects/{$project->id}")->assertOk()
            ->assertSee('Summary Co')->assertSee($project->owner->email)->assertSee('Open issues')->assertSee('42')
            ->assertDontSee($project->verification_token)
            ->assertDontSee('Keywords');

        $row = AuditLog::where('event', 'admin.project_viewed')->sole();
        $this->assertSame($project->id, $row->project_id);
        $this->assertSame($admin->id, $row->user_id);
        $this->get("/admin/projects/{$project->id}");
        $this->assertSame(2, AuditLog::where('event', 'admin.project_viewed')->count(), 'every opening is audited');
    }

    public function test_unknown_project_is_404_and_summary_is_not_a_membership_scoped_route(): void
    {
        $project = $this->createProject();
        $this->actingAs($this->superAdmin());
        $this->get('/admin/projects/999999')->assertNotFound();
        $this->get("/admin/projects/{$project->id}")->assertOk(); // not a member, still readable here
        $this->get("/projects/{$project->id}")->assertNotFound(); // but never through the project routes
    }

    public function test_project_text_is_escaped(): void
    {
        $this->createProject(attributes: ['name' => '<img src=x onerror=alert(1)>']);
        $this->actingAs($this->superAdmin())->get('/admin/projects')->assertDontSee('<img src=x', false);
    }

    public function test_platform_audit_shows_all_projects_and_platform_rows_with_filters(): void
    {
        $p1 = $this->createProject();
        $p2 = $this->createProject();
        AuditLog::create(['event' => 'project.updated', 'project_id' => $p1->id, 'user_id' => $p1->owner_id, 'meta' => ['user_name' => 'U1']]);
        AuditLog::create(['event' => 'project.updated', 'project_id' => $p2->id, 'user_id' => $p2->owner_id]);
        AuditLog::create(['event' => 'system_setting.changed', 'user_id' => 1]);
        $this->actingAs($this->superAdmin());

        $this->get('/admin/audit')->assertOk()->assertSee('project.updated')->assertSee('system_setting.changed');
        $this->assertSame(1, $this->get("/admin/audit?project={$p1->id}&event=project.updated")->viewData('logs')->total());
        $this->assertSame(0, $this->get('/admin/audit?from=2000-01-01&to=2000-01-02')->viewData('logs')->total());
        $this->get('/admin/audit?from=2000-01-01&to=2000-01-02')->assertSee('No audit entries match');
        $this->get("/admin/audit?user={$p2->owner_id}")->assertOk();
        $this->get('/admin/audit?project=1%20OR%201=1&event=%27%20OR%201=1%20--')->assertOk();
    }

    public function test_audit_detail_shows_old_and_new_values(): void
    {
        $log = AuditLog::create(['event' => 'role.changed', 'old_values' => ['role' => 'viewer'], 'new_values' => ['role' => 'editor']]);
        $this->actingAs($this->superAdmin())->get("/admin/audit/{$log->id}")->assertOk()->assertSee('viewer')->assertSee('editor')->assertSee('append-only');
    }

    public function test_audit_rows_cannot_be_changed_or_deleted_from_the_admin_area(): void
    {
        $log = AuditLog::create(['event' => 'x.y']);
        $this->actingAs($this->superAdmin());
        $this->delete("/admin/audit/{$log->id}")->assertStatus(405);
        $this->patch("/admin/audit/{$log->id}")->assertStatus(405);
        $this->post('/admin/audit')->assertStatus(405);
        $this->assertNotNull(AuditLog::find($log->id));
    }

    public function test_csv_export_of_the_filtered_log_is_audited_and_neutralises_formulas(): void
    {
        AuditLog::create(['event' => 'keep.me', 'subject_type' => '=HYPERLINK("http://x")']);
        AuditLog::create(['event' => 'other.event']);
        $admin = $this->superAdmin();

        $response = $this->actingAs($admin)->get('/admin/audit/export?event=keep.me');
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('keep.me', $csv);
        $this->assertStringNotContainsString('other.event', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);
        $this->assertSame(1, AuditLog::where('event', 'audit.exported')->where('user_id', $admin->id)->count());
    }
}
