<?php

declare(strict_types=1);

namespace Tests\Feature\Keywords;

use App\Enums\Role;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Google Data and Keywords sidebar entry pages: access empty state, redirect, picker; never another user's project. */
class ProjectEntryTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private const EMPTY = "You don&#039;t have access to any projects yet.";

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function cases(): array
    {
        $cases = [];
        foreach (['manager' => 'seo_manager', 'editor' => 'editor', 'viewer' => 'viewer'] as $label => $role) {
            foreach (['google', 'keywords'] as $page) {
                $cases["$label on $page"] = [$role, $page, "/$page"];
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    public function test_no_project_access_shows_the_empty_state_without_redirecting(string $role, string $page, string $uri): void
    {
        $this->createProject(); // someone else's project must stay invisible
        $user = User::factory()->create();

        $this->actingAs($user)->get($uri)->assertOk()->assertSee(self::EMPTY, false)->assertSee('accepted team member', false);
    }

    #[DataProvider('cases')]
    public function test_pending_invitation_is_not_membership(string $role, string $page, string $uri): void
    {
        $project = $this->createProject(attributes: ['name' => 'Secret Pending Shop']);
        $user = User::factory()->create();
        ProjectInvitation::create(['project_id' => $project->id, 'email' => $user->email, 'role' => $role,
            'token_hash' => hash('sha256', 'p'.$role.$page), 'expires_at' => now()->addDay()]);

        $this->actingAs($user)->get($uri)->assertOk()->assertSee(self::EMPTY, false)->assertDontSee('Secret Pending Shop');
        $this->actingAs($user)->get("/projects/{$project->id}/$page")->assertNotFound();
    }

    #[DataProvider('cases')]
    public function test_one_accepted_project_redirects_to_its_page(string $role, string $page, string $uri): void
    {
        $project = $this->createProject();
        $user = $this->userWithRole($project, Role::from($role));

        $this->actingAs($user)->get($uri)->assertRedirect("/projects/{$project->id}/$page");
    }

    #[DataProvider('cases')]
    public function test_several_projects_without_a_selection_show_a_picker_of_own_projects_only(string $role, string $page, string $uri): void
    {
        $a = $this->createProject(attributes: ['name' => 'Alpha Shop']);
        $b = $this->createProject(attributes: ['name' => 'Beta Blog']);
        $other = $this->createProject(attributes: ['name' => 'Foreign Store']);
        $user = $this->userWithRole($a, Role::from($role));
        ProjectUser::create(['project_id' => $b->id, 'user_id' => $user->id, 'role' => $role]);

        $this->actingAs($user)->get($uri)->assertOk()->assertSee('Choose a project')
            ->assertSee('Alpha Shop')->assertSee('Beta Blog')->assertDontSee('Foreign Store')
            ->assertSee("/projects/{$a->id}/$page", false)->assertDontSee("/projects/{$other->id}/$page", false);
    }

    #[DataProvider('cases')]
    public function test_the_selected_project_is_opened_directly(string $role, string $page, string $uri): void
    {
        $a = $this->createProject();
        $b = $this->createProject();
        $user = $this->userWithRole($a, Role::from($role));
        ProjectUser::create(['project_id' => $b->id, 'user_id' => $user->id, 'role' => $role]);

        $this->actingAs($user)->withSession(['current_project_id' => $b->id])->get($uri)->assertRedirect("/projects/{$b->id}/$page");
    }

    #[DataProvider('cases')]
    public function test_an_owner_is_redirected_to_the_project(string $role, string $page, string $uri): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get($uri)->assertRedirect("/projects/{$project->id}/$page");
    }

    public function test_sidebar_links_to_the_entry_page_without_a_project_and_to_the_project_with_one(): void
    {
        $lonely = User::factory()->create();
        $this->actingAs($lonely)->get('/projects')->assertSee('/google', false)->assertSee('/keywords', false)
            ->assertSee(route('google.overview'), false)->assertSee(route('keywords.overview'), false);

        $project = $this->createProject();
        $this->actingAs($project->owner)->get('/projects')->assertSee(route('google.index', $project), false)->assertSee(route('keywords.index', $project), false);
    }

    public function test_super_admin_keeps_the_project_list_link_and_sees_no_projects(): void
    {
        $project = $this->createProject(attributes: ['name' => 'Hidden From Admin']);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get('/projects')->assertDontSee(route('google.overview'), false)->assertDontSee(route('keywords.overview'), false);
        $this->actingAs($admin)->get('/google')->assertOk()->assertSee(self::EMPTY, false)->assertDontSee('Hidden From Admin');
        $this->actingAs($admin)->get("/projects/{$project->id}/google")->assertNotFound();
        $this->actingAs($admin)->get("/projects/{$project->id}/keywords")->assertNotFound();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/google')->assertRedirect('/login');
        $this->get('/keywords')->assertRedirect('/login');
    }
}
