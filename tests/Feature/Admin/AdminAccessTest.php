<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** A1.4 / TC-32 / TC-35: the whole /admin area is Super Admin only and never opens project data. */
class AdminAccessTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    /** @return list<string> GET admin URIs that need no parameter */
    private function adminGets(): array
    {
        return ['/admin', '/admin/users', '/admin/settings', '/admin/subscriptions', '/admin/projects', '/admin/audit', '/admin/audit/export', '/admin/problems', '/admin/alerts'];
    }

    public function test_every_non_super_admin_gets_403_on_every_admin_page_and_nothing_changes(): void
    {
        [$project] = $this->projectWithRole(Role::Owner);
        $viewer = $this->userWithRole($project, Role::Viewer);
        $manager = $this->userWithRole($project, Role::SeoManager);
        $stranger = User::factory()->create();
        $before = User::count();

        foreach ([$project->owner, $manager, $viewer, $stranger] as $user) {
            $this->actingAs($user);
            foreach ($this->adminGets() as $uri) {
                $this->get($uri)->assertForbidden();
            }
            $this->get("/admin/projects/{$project->id}")->assertForbidden();
            $this->post("/admin/users/{$viewer->id}/deactivate", ['confirmed' => 1])->assertForbidden();
            $this->delete("/admin/users/{$viewer->id}", ['confirmed' => 1])->assertForbidden();
            $this->patch('/admin/settings/crawler.max_pages', ['value' => 100])->assertForbidden();
            $this->post('/admin/subscriptions/plans', ['name' => 'X'])->assertForbidden();
        }

        $this->assertSame($before, User::count());
        $this->assertNull($viewer->fresh()->suspended_at);
        $this->assertDatabaseCount('system_settings', 0);
        $this->assertDatabaseCount('subscription_plans', 0);
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach ($this->adminGets() as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }
    }

    public function test_suspended_super_admin_is_signed_out(): void
    {
        $admin = $this->superAdmin();
        $admin->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($admin)->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_super_admin_opens_every_admin_page(): void
    {
        $this->actingAs($this->superAdmin());
        foreach ($this->adminGets() as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    public function test_super_admin_who_is_not_a_member_still_gets_404_on_project_routes(): void
    {
        $project = $this->createProject();
        $admin = $this->superAdmin();

        $this->actingAs($admin);
        foreach (["/projects/{$project->id}", "/projects/{$project->id}/settings", "/projects/{$project->id}/team", "/projects/{$project->id}/crawls", "/projects/{$project->id}/audit"] as $uri) {
            $this->get($uri)->assertNotFound();
        }
    }

    public function test_admin_projects_and_audit_have_no_write_routes(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            // The only write is the platform-level Active/Inactive switch of a project (confirmed, audited, never touches project content).
            if ($route->uri() === 'admin/projects/{target}/status/{state}') {
                $this->assertSame(['POST'], array_values(array_diff($route->methods(), ['GET', 'HEAD'])));

                continue;
            }
            if (str_starts_with($route->uri(), 'admin/projects') || str_starts_with($route->uri(), 'admin/audit')) {
                $this->assertSame([], array_diff($route->methods(), ['GET', 'HEAD']), $route->uri().' must be read-only');
            }
        }
    }

    public function test_every_admin_route_has_super_admin_and_a_rate_limiter(): void
    {
        $count = 0;
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin')) {
                $mw = $route->gatherMiddleware();
                $this->assertContains('super_admin', $mw, $route->uri());
                $this->assertContains('auth', $mw, $route->uri());
                $this->assertContains('verified', $mw, $route->uri());
                $this->assertContains('throttle:admin', $mw, $route->uri());
                $count++;
            }
        }
        $this->assertGreaterThan(20, $count);
    }

    public function test_admin_routes_do_not_use_the_project_parameter(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin')) {
                $this->assertStringNotContainsString('{project}', $route->uri());
            }
        }
    }

    public function test_login_redirects_super_admin_to_admin_home_and_others_to_projects(): void
    {
        $admin = User::factory()->create(['email' => 'root@example.com', 'is_super_admin' => false]);
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->post('/login', ['email' => 'root@example.com', 'password' => 'password'])->assertRedirect('/admin');
        $this->assertSame(1, AuditLog::where('event', 'user.login')->where('meta->super_admin', true)->count());

        $this->post('/logout');
        $user = User::factory()->create(['email' => 'normal@example.com']);
        $this->post('/login', ['email' => 'normal@example.com', 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_sidebar_shows_administration_only_to_super_admins(): void
    {
        $this->actingAs($this->superAdmin())->get('/projects')->assertSee('System settings')->assertSee('Platform alerts');
        $this->actingAs(User::factory()->create())->get('/projects')->assertDontSee('System settings')->assertDontSee('Platform alerts');
    }

    public function test_deactivated_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'off@example.com']);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->post('/login', ['email' => 'off@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
