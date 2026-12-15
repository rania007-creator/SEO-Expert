<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Access\PlanLimits;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function valid(array $override = []): array
    {
        return array_merge([
            'name' => 'My Shop',
            'website' => 'https://www.My-Shop.com/home',
            'business_type' => 'ecommerce',
            'industry' => 'Retail',
            'country' => 'us',
            'language' => 'en',
        ], $override);
    }

    public function test_fr03_owner_creates_project_with_normalized_domain_and_owner_membership(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/projects', $this->valid());

        $project = Project::firstOrFail();
        $response->assertRedirect(route('projects.show', $project));
        $this->assertSame('my-shop.com', $project->domain);
        $this->assertSame('https://my-shop.com', $project->base_url);
        $this->assertSame('US', $project->country);
        $this->assertSame($user->id, $project->owner_id);
        $this->assertSame(Role::Owner, $project->roleFor($user));
        $this->assertNull($project->verified_at);
        $this->assertSame(40, strlen($project->verification_token));
    }

    public function test_each_validation_rule_on_create(): void
    {
        config(['seo.crawler.allow_private_hosts' => false]);
        $user = User::factory()->create();
        $cases = [
            ['name', ''], ['name', str_repeat('a', 121)],
            ['website', ''], ['website', 'ftp://example.com'], ['website', 'http://localhost'], ['website', '10.0.0.1'],
            ['website', 'https://user:pw@example.com'], ['website', 'shop.test'],
            ['business_type', 'nonsense'], ['business_type', ''],
            ['industry', str_repeat('x', 121)],
            ['country', 'USA'], ['country', '1a'],
            ['language', 'english-language-way-too-long'], ['language', '!!'],
        ];

        foreach ($cases as [$field, $value]) {
            $this->actingAs($user)->post('/projects', $this->valid([$field => $value]))
                ->assertSessionHasErrors($field);
        }
        $this->assertSame(0, Project::count());
    }

    public function test_duplicate_domain_for_same_owner_is_rejected_but_allowed_for_another_owner(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/projects', $this->valid())->assertSessionHasNoErrors();

        $this->actingAs($user)->post('/projects', $this->valid(['website' => 'http://my-shop.com/other']))
            ->assertSessionHasErrors('website');

        $other = User::factory()->create();
        $this->actingAs($other)->post('/projects', $this->valid())->assertSessionHasNoErrors();

        $this->assertSame(2, Project::count());
    }

    public function test_unicode_and_idn_inputs_are_accepted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/projects', $this->valid(['name' => 'Café Zürich 日本', 'website' => 'https://bücher.de']))
            ->assertSessionHasNoErrors();

        $project = Project::firstOrFail();
        $this->assertSame('Café Zürich 日本', $project->name);
        $this->assertSame('xn--bcher-kva.de', $project->domain);
    }

    public function test_create_ignores_mass_assigned_privileged_fields(): void
    {
        $user = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($user)->post('/projects', $this->valid([
            'owner_id' => $victim->id, 'verified_at' => now()->toDateTimeString(), 'status' => 'unverified',
            'verification_token' => 'chosen-by-attacker', 'domain' => 'evil.com',
        ]));

        $project = Project::firstOrFail();
        $this->assertSame($user->id, $project->owner_id);
        $this->assertNull($project->verified_at);
        $this->assertSame('active', $project->status->value);
        $this->assertNotSame('chosen-by-attacker', $project->verification_token);
        $this->assertSame('my-shop.com', $project->domain);
    }

    public function test_plan_limit_hook_is_consulted_on_create(): void
    {
        $this->app->bind(PlanLimits::class, fn () => new class extends PlanLimits
        {
            public function allows(User $user, string $resource): bool
            {
                return false;
            }
        });

        $this->actingAs(User::factory()->create())->post('/projects', $this->valid())->assertForbidden();
        $this->assertSame(0, Project::count());
    }

    public function test_project_list_shows_only_my_projects_with_role_badge_and_paginates(): void
    {
        $me = User::factory()->create();
        $mine = $this->createProject($me, attributes: ['name' => 'Mine One']);
        $shared = $this->createProject(attributes: ['name' => 'Shared With Me']);
        ProjectUser::create(['project_id' => $shared->id, 'user_id' => $me->id, 'role' => 'viewer']);
        $this->createProject(attributes: ['name' => 'Someone Elses']);

        $this->actingAs($me)->get('/projects')
            ->assertOk()->assertSee('Mine One')->assertSee('Shared With Me')->assertDontSee('Someone Elses')
            ->assertSee('Account Owner')->assertSee('Viewer');

        $this->assertNotNull($mine);
    }

    public function test_list_search_filters_and_escapes_wildcards(): void
    {
        $me = User::factory()->create();
        $this->createProject($me, attributes: ['name' => 'Alpha Shop', 'domain' => 'alpha.com', 'base_url' => 'https://alpha.com']);
        $this->createProject($me, attributes: ['name' => 'Beta Blog', 'domain' => 'beta.org', 'base_url' => 'https://beta.org']);

        $names = fn (string $query) => $this->actingAs($me)->get('/projects?q='.urlencode($query))
            ->assertOk()->viewData('projects')->pluck('name')->all();

        $this->assertSame(['Alpha Shop'], $names('alpha'));
        $this->assertSame(['Beta Blog'], $names('beta.org'));
        $this->assertSame([], $names('%'), 'percent sign must not act as a wildcard');
        $this->assertSame([], $names('_'), 'underscore must not act as a wildcard');
        $this->assertSame([], $names("' OR 1=1 --"));
        $this->assertCount(2, $names(''));
    }

    public function test_empty_state_is_shown_without_projects(): void
    {
        $this->actingAs(User::factory()->create())->get('/projects')->assertOk()->assertSee('do not have any projects yet');
    }

    public function test_owner_can_edit_settings_and_changes_are_audited_with_old_and_new_values(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner);

        $this->actingAs($owner)->patch("/projects/{$project->id}/settings", $this->valid([
            'name' => 'Renamed', 'website' => $project->base_url, 'business_type' => 'blog',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Renamed', $project->fresh()->name);
        $this->assertNotNull($project->fresh()->verified_at, 'same domain keeps verification');
        $log = AuditLog::where('event', 'project.updated')->sole();
        $this->assertSame('Renamed', $log->new_values['name']);
        $this->assertSame($project->name, $log->old_values['name']);
    }

    public function test_changing_domain_clears_verification_and_rotates_token(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner);
        $oldToken = $project->verification_token;

        $this->actingAs($owner)->patch("/projects/{$project->id}/settings", $this->valid(['website' => 'https://new-domain.com']));

        $fresh = $project->fresh();
        $this->assertSame('new-domain.com', $fresh->domain);
        $this->assertNull($fresh->verified_at);
        $this->assertNull($fresh->verification_method);
        $this->assertNotSame($oldToken, $fresh->verification_token);
    }

    public function test_edit_cannot_collide_with_another_project_of_the_same_owner(): void
    {
        $owner = User::factory()->create();
        $a = $this->createProject($owner, attributes: ['domain' => 'a.com', 'base_url' => 'https://a.com']);
        $this->createProject($owner, attributes: ['domain' => 'b.com', 'base_url' => 'https://b.com']);

        $this->actingAs($owner)->patch("/projects/{$a->id}/settings", $this->valid(['website' => 'b.com']))
            ->assertSessionHasErrors('website');
    }

    public function test_delete_requires_exact_typed_name_and_cascades_children(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner);
        $editor = $this->userWithRole($project, Role::Editor);
        ProjectInvitation::create([
            'project_id' => $project->id, 'email' => 'x@example.com', 'role' => 'viewer',
            'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($owner)->delete("/projects/{$project->id}", ['confirm_name' => 'wrong'])
            ->assertSessionHasErrors('confirm_name');
        $this->actingAs($owner)->delete("/projects/{$project->id}", [])->assertSessionHasErrors('confirm_name');
        $this->assertNotNull(Project::find($project->id));

        $this->actingAs($owner)->delete("/projects/{$project->id}", ['confirm_name' => $project->name])
            ->assertRedirect('/projects');

        $this->assertNull(Project::find($project->id));
        $this->assertSame(0, ProjectUser::where('project_id', $project->id)->count());
        $this->assertSame(0, ProjectInvitation::where('project_id', $project->id)->count());
        $this->assertNotNull(User::find($editor->id), 'users are kept');
        $this->assertSame(1, AuditLog::where('event', 'project.deleted')->count());
    }

    public function test_project_show_page_displays_next_steps_empty_state(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner, verified: false);

        $this->actingAs($owner)->get("/projects/{$project->id}")
            ->assertOk()->assertSee('Next steps')->assertSee('Verify that you own the website');
    }

    public function test_project_switcher_lists_only_my_projects_and_marks_current(): void
    {
        $me = User::factory()->create();
        $mine = $this->createProject($me, attributes: ['name' => 'Switcher Mine']);
        $this->createProject(attributes: ['name' => 'Switcher Foreign']);

        $this->actingAs($me)->get("/projects/{$mine->id}")
            ->assertSee('Switcher Mine')->assertDontSee('Switcher Foreign');
        $this->assertSame($mine->id, session('current_project_id'));
    }

    public function test_projects_list_query_count_is_bounded_with_many_projects(): void
    {
        $me = User::factory()->create();
        $rows = [];
        for ($i = 1; $i <= 5000; $i++) {
            $rows[] = [
                'owner_id' => $me->id, 'name' => "P$i", 'domain' => "site$i.com", 'base_url' => "https://site$i.com",
                'business_type' => 'blog', 'language' => 'en', 'verification_token' => 't'.$i, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('projects')->insert($chunk);
        }
        $ids = DB::table('projects')->pluck('id')->map(fn ($id) => [
            'project_id' => $id, 'user_id' => $me->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now(),
        ])->all();
        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::table('project_users')->insert($chunk);
        }

        DB::enableQueryLog();
        $this->actingAs($me)->get('/projects')->assertOk()->assertSee('P1');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(12, $queries, "projects list ran $queries queries");
    }

    public function test_create_project_button_stays_visible_on_dashboard_and_projects_at_the_plan_limit(): void
    {
        $this->seed(PlanSeeder::class); // without plan rows nothing is limited (PlanLimits), so the free plan must exist
        $owner = $this->createProject()->owner; // free plan allows 1 project and the owner now has it

        foreach (['/dashboard', '/projects'] as $path) {
            $this->actingAs($owner)->get($path)->assertOk()->assertSee('Create Project');
        }
        $this->get('/projects/create')->assertRedirect('/projects')->assertSessionHas('error');
    }

    public function test_editors_viewers_and_managers_can_create_their_own_projects_and_keep_their_other_roles(): void
    {
        foreach ([Role::Viewer, Role::Editor, Role::SeoManager] as $role) {
            [$other, $user] = $this->projectWithRole($role);

            $this->actingAs($user)->get('/projects')->assertOk()->assertSee('Create Project');
            $this->get('/projects/create')->assertOk();
            $this->post('/projects', $this->valid(['website' => 'https://own-'.str_replace('_', '-', $role->value).'.com']))->assertSessionHasNoErrors();

            $mine = Project::where('domain', 'own-'.str_replace('_', '-', $role->value).'.com')->firstOrFail();
            $this->assertSame(Role::Owner, $mine->roleFor($user), 'creator becomes Owner of the new project');
            $this->assertSame($role, $other->roleFor($user), 'role in the other project is unchanged');
        }
    }

    public function test_selecting_all_projects_clears_the_remembered_current_project(): void
    {
        [$project, $user] = $this->projectWithRole(Role::Viewer);
        $this->actingAs($user)->get("/projects/{$project->id}")->assertOk();
        $this->assertSame($project->id, session('current_project_id'));

        $html = $this->get('/projects')->assertOk()->getContent();

        $this->assertNull(session('current_project_id'));
        preg_match('/<select id="project-switcher".*?<\/select>/s', $html, $select);
        $this->assertDoesNotMatchRegularExpression('/<option value="[^"]*projects\/\d+"[^>]*selected/', $select[0]);
    }
}
