<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** The sidebar "Team" entry is always visible and leads somewhere useful for every kind of user. */
class TeamOverviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_team_link_is_in_the_sidebar_for_every_role_and_for_users_without_projects(): void
    {
        $this->actingAs(User::factory()->create())->get('/projects')->assertOk()->assertSee(route('team.index'), false);

        foreach ([Role::Owner, Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            [$project, $user] = $this->projectWithRole($role);
            $this->actingAs($user)->get("/projects/{$project->id}")->assertOk()->assertSee(route('team.index'), false);
        }
    }

    public function test_user_who_owns_no_project_sees_the_explanation_then_the_add_project_button(): void
    {
        [, $viewer] = $this->projectWithRole(Role::Viewer);

        $response = $this->actingAs($viewer)->get('/team')->assertOk()
            ->assertSeeInOrder(['You are not the owner of any project yet', 'you first have to create a project', 'Add Project']);
        $response->assertSee(route('projects.create'), false);
    }

    public function test_user_with_no_memberships_at_all_sees_the_same_empty_state(): void
    {
        $this->actingAs(User::factory()->create())->get('/team')->assertOk()->assertSee('Add Project');
    }

    public function test_owner_of_a_single_project_is_sent_to_its_team_page(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner);

        $this->actingAs($owner)->get('/team')->assertRedirect(route('projects.team', $project));
    }

    public function test_owner_of_several_projects_goes_to_the_open_one_or_picks(): void
    {
        [$first, $owner] = $this->projectWithRole(Role::Owner);
        $second = $this->createProject($owner, attributes: ['name' => 'Second Site', 'domain' => 'second-site.com', 'base_url' => 'https://second-site.com']);

        $this->actingAs($owner)->get('/team')->assertOk()->assertSee('Choose a project')->assertSee('Second Site');

        $this->get("/projects/{$second->id}")->assertOk();
        $this->get('/team')->assertRedirect(route('projects.team', $second));
    }

    public function test_viewer_only_project_is_never_offered_even_when_it_is_open(): void
    {
        [$project, $viewer] = $this->projectWithRole(Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}")->assertOk();
        $this->get('/team')->assertOk()->assertSee('Add Project');
        $this->get("/projects/{$project->id}/team")->assertForbidden();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/team')->assertRedirect('/login');
    }
}
