<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Http\Middleware\SetCurrentProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** The main (user-level) dashboard: one overview of every accessible project, no project selection, no foreign projects, SEO figures labelled as sample. */
class MainDashboardTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_guest_is_sent_to_login_and_super_admin_to_administration(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->actingAs($this->superAdmin())->get('/dashboard')->assertRedirect(route('admin.home'));
    }

    public function test_a_user_without_projects_sees_the_empty_workspace_state(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()
            ->assertSee('Your workspace is empty')
            ->assertDontSee('Sample figures');
    }

    public function test_it_lists_every_accessible_project_without_selecting_one(): void
    {
        $owner = User::factory()->create();
        $a = $this->createProject($owner, true, ['name' => 'Alpha Shop']);
        $b = $this->createProject($owner, false, ['name' => 'Beta Blog']);
        $shared = $this->createProject(null, true, ['name' => 'Gamma Shared']);
        $this->userWithRole($shared, Role::Viewer); // another member; the owner above is not part of this project

        $this->actingAs($owner)->withSession([])->get('/dashboard')
            ->assertOk()
            ->assertSee('Welcome back')
            ->assertSee('Alpha Shop')->assertSee('Beta Blog')
            ->assertDontSee('Gamma Shared')
            ->assertSee('Sample figures')
            ->assertSee('workspaceDashboard', false)
            ->assertSee(route('seo-dashboard.index', $a), false)   // verified project: link to its own SEO Dashboard
            ->assertDontSee(route('seo-dashboard.index', $b), false) // unverified project: no project page link that would be refused
            ->assertSee(route('projects.show', $b), false);
    }

    public function test_a_member_sees_the_project_they_were_added_to_and_nothing_else(): void
    {
        $mine = $this->createProject(null, true, ['name' => 'Shared With Me']);
        $other = $this->createProject(null, true, ['name' => 'Somebody Elses Site', 'domain' => 'private-site.example']);
        $viewer = $this->userWithRole($mine, Role::Viewer);

        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('Shared With Me')
            ->assertDontSee('Somebody Elses Site')->assertDontSee('private-site.example')
            ->assertDontSee("/projects/{$other->id}", false);
    }

    public function test_the_page_does_not_depend_on_the_current_project_and_clears_it(): void
    {
        $project = $this->createProject();
        $this->actingAs($project->owner)->withSession(['current_project_id' => $project->id])->get('/dashboard')->assertOk();
        $this->assertNull(session(SetCurrentProject::SESSION_KEY));
    }

    public function test_quick_actions_use_the_project_less_entry_pages(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get('/dashboard')->assertOk()
            ->assertSee(route('keywords.overview'), false)->assertSee(route('reports.overview'), false)
            ->assertSee(route('actions.overview'), false)->assertSee(route('crawls.overview'), false)
            ->assertSee(route('projects.create'), false);
    }

    public function test_only_an_owner_gets_the_verify_task_and_the_page_is_not_the_project_seo_dashboard(): void
    {
        $project = $this->createProject(null, false, ['name' => 'Unverified Site']);
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($project->owner)->get('/dashboard')->assertOk()->assertSee('Website not verified yet')->assertDontSee('SEO Health Score');
        $this->actingAs($viewer)->get('/dashboard')->assertOk()->assertDontSee('Website not verified yet')->assertSee('Unverified Site');
    }
}
