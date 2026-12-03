<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

class AdminAndSeedingTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_super_admin_lists_users_but_others_are_forbidden(): void
    {
        User::factory()->create(['name' => 'Listed Person']);

        $this->actingAs($this->superAdmin())->get('/admin/users')->assertOk()->assertSee('Listed Person');
        $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();
        auth()->logout();
        $this->get('/admin/users')->assertRedirect('/login');
    }

    public function test_project_owner_is_not_a_super_admin(): void
    {
        [, $owner] = $this->projectWithRole(Role::Owner);

        $this->actingAs($owner)->get('/admin/users')->assertForbidden();
    }

    public function test_admin_search_filters_users_and_paginates(): void
    {
        User::factory()->create(['name' => 'Zed Findable', 'email' => 'zed@example.com']);
        User::factory()->count(30)->create();

        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/users?q=zed')->assertSee('zed@example.com');
        $page = $this->actingAs($admin)->get('/admin/users')->viewData('users');
        $this->assertSame(25, $page->count());
        $this->assertGreaterThan(25, $page->total());
    }

    public function test_admin_menu_item_only_for_super_admin(): void
    {
        $this->actingAs($this->superAdmin())->get('/projects')->assertSee('Platform users');
        $this->actingAs(User::factory()->create())->get('/projects')->assertDontSee('Platform users');
    }

    public function test_super_admin_seeder_reads_config_and_skips_when_unset(): void
    {
        config(['seo.admin.email' => null, 'seo.admin.password' => null]);
        $this->seed(SuperAdminSeeder::class);
        $this->assertSame(0, User::where('is_super_admin', true)->count());

        // config() values keep working after `php artisan config:cache`, unlike env().
        config(['seo.admin.email' => 'Root@Example.com', 'seo.admin.password' => 'Adm1nStrongPass']);
        $this->seed(SuperAdminSeeder::class);

        $admin = User::where('email', 'root@example.com')->firstOrFail();
        $this->assertTrue($admin->is_super_admin);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('Adm1nStrongPass', $admin->password));
    }

    public function test_demo_accounts_are_never_seeded_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        app(DatabaseSeeder::class)->run(); // call directly: db:seed asks for confirmation in production

        $this->assertSame(0, User::where('email', 'like', '%@demo.local')->count());
        $this->assertSame(0, Project::count());
    }

    public function test_demo_seeder_creates_a_user_per_role_and_two_projects_and_is_repeatable(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(4, User::count());
        $this->assertSame(2, Project::count());
        $acme = Project::where('domain', 'acme-store.com')->firstOrFail();
        foreach (['owner' => Role::Owner, 'manager' => Role::SeoManager, 'editor' => Role::Editor, 'viewer' => Role::Viewer] as $name => $role) {
            $user = User::where('email', "$name@demo.local")->firstOrFail();
            $this->assertSame($role, $acme->roleFor($user), $name);
        }
        $blog = Project::where('domain', 'demo-blog.org')->firstOrFail();
        $this->assertSame(Role::Viewer, $blog->roleFor(User::where('email', 'owner@demo.local')->first()));
        $this->assertSame(1, $acme->invitations()->count());
    }

    public function test_database_seeder_runs_cleanly(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(4, User::count());
    }
}
