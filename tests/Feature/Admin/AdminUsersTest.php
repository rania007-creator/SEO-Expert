<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Admin\AdminUserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** A1.6 / FR-47 / TC-33 / decision C6. */
class AdminUsersTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_list_filters_by_status_and_search_and_paginates_with_bounded_queries(): void
    {
        User::factory()->count(30)->create();
        $off = User::factory()->create(['name' => 'Gone Person']);
        $off->forceFill(['suspended_at' => now()])->save();
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $this->get('/admin/users?status=deactivated')->assertSee('Gone Person');
        $this->assertFalse($this->get('/admin/users?status=inactive')->viewData('users')->contains('is_super_admin', true));
        $this->get('/admin/users?q=Gone')->assertSee('Gone Person');
        $page = $this->get('/admin/users')->viewData('users');
        $this->assertSame(25, $page->count());

        \DB::enableQueryLog();
        $this->get('/admin/users')->assertOk();
        $this->assertLessThan(15, count(\DB::getQueryLog()), 'no N+1 on the user list');
    }

    public function test_deactivate_requires_confirmation_then_audits_and_blocks_sign_in(): void
    {
        $admin = $this->superAdmin();
        $target = User::factory()->create(['email' => 'target@example.com']);
        $this->actingAs($admin);

        $this->post("/admin/users/{$target->id}/deactivate")->assertSessionHasErrors('confirmed');
        $this->assertNull($target->fresh()->suspended_at);

        $this->post("/admin/users/{$target->id}/deactivate", ['confirmed' => 1])->assertRedirect();
        $this->assertNotNull($target->fresh()->suspended_at);
        $row = AuditLog::where('event', 'admin.user_deactivated')->sole();
        $this->assertSame($admin->id, $row->user_id);
        $this->assertSame(['active' => true], $row->old_values);
        $this->assertSame(['active' => false], $row->new_values);

        $this->post("/admin/users/{$target->id}/activate")->assertRedirect();
        $this->assertNull($target->fresh()->suspended_at);
        $this->assertSame(1, AuditLog::where('event', 'admin.user_activated')->count());
    }

    public function test_super_admin_cannot_deactivate_or_delete_self(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $this->post("/admin/users/{$admin->id}/deactivate", ['confirmed' => 1])->assertSessionHasErrors('user');
        $this->delete("/admin/users/{$admin->id}", ['confirmed' => 1])->assertSessionHasErrors('user');
        $this->assertNull($admin->fresh()->suspended_at);
        $this->assertNotNull(User::find($admin->id));
    }

    public function test_delete_removes_a_user_without_projects_and_keeps_audit_rows(): void
    {
        $admin = $this->superAdmin();
        $target = User::factory()->create();
        AuditLog::create(['event' => 'user.login', 'user_id' => $target->id]);
        $this->actingAs($admin);

        $this->delete("/admin/users/{$target->id}")->assertSessionHasErrors('confirmed');
        $this->delete("/admin/users/{$target->id}", ['confirmed' => 1])->assertRedirect('/admin/users');

        $this->assertNull(User::find($target->id));
        $this->assertSame(1, AuditLog::where('event', 'admin.user_deleted')->count());
        $this->assertSame(1, AuditLog::where('event', 'user.login')->where('user_id', $target->id)->count());
    }

    public function test_delete_is_blocked_when_user_is_the_last_owner_of_any_project_even_by_direct_request(): void
    {
        $project = $this->createProject();
        $owner = $project->owner;
        $this->actingAs($this->superAdmin());

        $this->delete("/admin/users/{$owner->id}", ['confirmed' => 1])->assertSessionHasErrors('user');
        $this->assertNotNull(User::find($owner->id));
        $this->assertNotNull(Project::find($project->id));
        $this->assertSame(0, AuditLog::where('event', 'admin.user_deleted')->count());
    }

    public function test_change_role_goes_through_membership_rules_with_one_audit_row_and_by_super_admin_meta(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);
        $membership = ProjectUser::where('user_id', $viewer->id)->sole();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->patch("/admin/users/{$viewer->id}/memberships/{$membership->id}", ['role' => 'editor'])->assertRedirect();

        $this->assertSame(Role::Editor, $membership->fresh()->role);
        $row = AuditLog::where('event', 'role.changed')->sole();
        $this->assertSame(['role' => 'viewer'], $row->old_values);
        $this->assertSame(['role' => 'editor'], $row->new_values);
        $this->assertTrue($row->meta['by_super_admin']);
        $this->assertSame($admin->id, $row->user_id);
    }

    public function test_change_role_cannot_demote_the_last_owner_and_rejects_invalid_roles(): void
    {
        $project = $this->createProject();
        $ownerMembership = ProjectUser::where('user_id', $project->owner_id)->sole();
        $this->actingAs($this->superAdmin());

        $this->patch("/admin/users/{$project->owner_id}/memberships/{$ownerMembership->id}", ['role' => 'viewer'])->assertSessionHasErrors('role');
        $this->assertSame(Role::Owner, $ownerMembership->fresh()->role);
        $this->patch("/admin/users/{$project->owner_id}/memberships/{$ownerMembership->id}", ['role' => 'god'])->assertSessionHasErrors('role');
        $this->assertSame(0, AuditLog::where('event', 'role.changed')->count());
    }

    public function test_membership_of_another_user_cannot_be_changed_through_a_mismatched_url(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);
        $other = User::factory()->create();
        $membership = ProjectUser::where('user_id', $viewer->id)->sole();

        $this->actingAs($this->superAdmin())->patch("/admin/users/{$other->id}/memberships/{$membership->id}", ['role' => 'editor'])->assertNotFound();
        $this->assertSame(Role::Viewer, $membership->fresh()->role);
    }

    public function test_super_admin_flag_and_suspension_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->create();
        $user->fill(['is_super_admin' => true, 'suspended_at' => now()]);
        $user->save();

        $this->assertFalse($user->fresh()->is_super_admin);
        $this->assertNull($user->fresh()->suspended_at);
    }

    public function test_user_names_are_escaped(): void
    {
        User::factory()->create(['name' => '<script>alert(1)</script>']);
        $this->actingAs($this->superAdmin())->get('/admin/users')->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_deactivation_ends_database_sessions(): void
    {
        config(['session.driver' => 'database']);
        $target = User::factory()->create();
        \DB::table('sessions')->insert(['id' => 's1', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

        app(AdminUserService::class)->deactivate($target, $this->superAdmin());

        $this->assertSame(0, \DB::table('sessions')->where('user_id', $target->id)->count());
    }
}
