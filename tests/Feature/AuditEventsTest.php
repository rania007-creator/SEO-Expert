<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** M1.8: each event writes exactly one row with correct old/new values. */
class AuditEventsTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function only(string $event): AuditLog
    {
        $this->assertSame(1, AuditLog::where('event', $event)->count(), "expected exactly one $event row");

        return AuditLog::where('event', $event)->sole();
    }

    public function test_user_registered_login_logout(): void
    {
        $this->post('/register', [
            'name' => 'Jane', 'email' => 'jane@example.com', 'password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1',
        ]);
        $registered = $this->only('user.registered');
        $this->assertSame('jane@example.com', $registered->new_values['email']);
        $this->assertSame(0, AuditLog::where('event', 'user.login')->count(), 'a registration waits for approval and does not sign in');
        User::where('email', 'jane@example.com')->update(['approval_status' => 'approved']);

        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'Str0ngPassword1']);
        $this->post('/logout');
        $this->only('user.logout');

        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'Str0ngPassword1']);
        $logins = AuditLog::where('event', 'user.login')->orderBy('id')->get();
        $this->assertCount(2, $logins);
        $this->assertSame(User::where('email', 'jane@example.com')->value('id'), $logins->last()->user_id);
        $this->assertNotNull($logins->last()->ip);
    }

    public function test_failed_login_is_not_recorded_as_login(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);

        $this->assertSame(0, AuditLog::where('event', 'user.login')->count());
    }

    public function test_password_changed_via_profile_and_reset(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/password', [
            'current_password' => 'password', 'password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1',
        ]);
        $this->assertSame('profile', $this->only('user.password_changed')->meta['via']);
        auth()->logout();

        Notification::fake();
        $this->post('/forgot-password', ['email' => $user->email]);
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'An0therStrongPass', 'password_confirmation' => 'An0therStrongPass',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, AuditLog::where('event', 'user.password_changed')->count());
    }

    public function test_project_created_updated_deleted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/projects', [
            'name' => 'Audit Me', 'website' => 'audit-me.com', 'business_type' => 'blog',
        ]);
        $project = Project::firstOrFail();
        $created = $this->only('project.created');
        $this->assertSame($project->id, $created->project_id);
        $this->assertSame('audit-me.com', $created->new_values['domain']);

        $this->actingAs($user)->patch("/projects/{$project->id}/settings", [
            'name' => 'Audit Renamed', 'website' => 'audit-me.com', 'business_type' => 'blog',
        ]);
        $updated = $this->only('project.updated');
        $this->assertSame(['name' => 'Audit Me'], $updated->old_values);
        $this->assertSame(['name' => 'Audit Renamed'], $updated->new_values);

        $this->actingAs($user)->delete("/projects/{$project->id}", ['confirm_name' => 'Audit Renamed']);
        $deleted = $this->only('project.deleted');
        $this->assertSame('Audit Renamed', $deleted->old_values['name']);
        $this->assertSame($project->id, $deleted->project_id, 'row survives the project');
    }

    public function test_updating_without_changes_logs_an_event_with_empty_diff_only_once(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner);
        $this->actingAs($owner)->patch("/projects/{$project->id}/settings", [
            'name' => $project->name, 'website' => $project->base_url, 'business_type' => $project->business_type->value,
            'industry' => $project->industry, 'country' => $project->country, 'language' => $project->language,
        ]);

        $this->assertSame(1, AuditLog::where('event', 'project.updated')->count());
        $this->assertNull($this->only('project.updated')->old_values);
    }

    public function test_member_invite_accept_role_change_remove_events(): void
    {
        Mail::fake();
        [$project, $owner] = $this->projectWithRole(Role::Owner);
        $this->actingAs($owner)->post("/projects/{$project->id}/team/invitations", ['email' => 'm@example.com', 'role' => 'viewer']);
        $invited = $this->only('member.invited');
        $this->assertEquals(['email' => 'm@example.com', 'role' => 'viewer'], $invited->new_values);

        $invitation = ProjectInvitation::firstOrFail();
        $plain = 'known-token';
        $invitation->forceFill(['token_hash' => ProjectInvitation::hashToken($plain)])->save();
        $member = User::factory()->create(['email' => 'm@example.com']);
        $this->actingAs($member)->post("/invitations/$plain");
        $this->assertSame('viewer', $this->only('member.invitation_accepted')->new_values['role']);

        $membership = ProjectUser::where('user_id', $member->id)->first();
        $this->actingAs($owner)->patch("/projects/{$project->id}/team/members/{$membership->id}", ['role' => 'editor']);
        $role = $this->only('role.changed');
        $this->assertSame(['role' => 'viewer'], $role->old_values);
        $this->assertSame(['role' => 'editor'], $role->new_values);
        $this->assertSame($project->id, $role->project_id);

        $this->actingAs($owner)->delete("/projects/{$project->id}/team/members/{$membership->id}");
        $this->assertSame('editor', $this->only('member.removed')->old_values['role']);
    }

    public function test_invitation_revoked_event(): void
    {
        Mail::fake();
        [$project, $owner] = $this->projectWithRole(Role::Owner);
        $this->actingAs($owner)->post("/projects/{$project->id}/team/invitations", ['email' => 'm@example.com', 'role' => 'viewer']);
        $invitation = ProjectInvitation::firstOrFail();

        $this->actingAs($owner)->delete("/projects/{$project->id}/team/invitations/{$invitation->id}");

        $this->assertSame('m@example.com', $this->only('member.invitation_revoked')->old_values['email']);
    }

    public function test_audit_rows_are_append_only_through_the_model(): void
    {
        $row = AuditLog::create(['event' => 'x']);

        $this->expectException(\LogicException::class);
        AuditLog::destroy($row->id);
    }
}
