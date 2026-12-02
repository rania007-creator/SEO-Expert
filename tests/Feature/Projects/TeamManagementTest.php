<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Exceptions\InvitationException;
use App\Exceptions\LastOwnerException;
use App\Mail\ProjectInvitationMail;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Access\InvitationService;
use App\Services\Access\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->project, $this->owner] = $this->projectWithRole(Role::Owner);
    }

    /** Sends an invitation through the real endpoint and returns [invitation, plain token]. */
    private function invite(string $email, string $role = 'editor'): array
    {
        Mail::fake();
        $this->actingAs($this->owner)->post("/projects/{$this->project->id}/team/invitations", ['email' => $email, 'role' => $role])
            ->assertSessionHasNoErrors();

        $token = null;
        Mail::assertSent(ProjectInvitationMail::class, function (ProjectInvitationMail $mail) use (&$token) {
            $token = basename(parse_url($mail->acceptUrl, PHP_URL_PATH));

            return true;
        });

        return [ProjectInvitation::where('email', mb_strtolower($email))->latest('id')->firstOrFail(), $token];
    }

    public function test_invite_sends_mail_stores_hashed_single_use_token_for_seven_days(): void
    {
        Carbon::setTestNow('2026-07-01 10:00:00');

        [$invitation, $token] = $this->invite('New.Person@Example.com', 'seo_manager');

        $this->assertSame('new.person@example.com', $invitation->email);
        $this->assertSame(Role::SeoManager, $invitation->role);
        $this->assertSame(ProjectInvitation::hashToken($token), $invitation->token_hash);
        $this->assertNotSame($token, $invitation->token_hash);
        $this->assertSame('2026-07-08 10:00:00', $invitation->expires_at->format('Y-m-d H:i:s'));
        $this->assertSame(48, strlen($token));
        Carbon::setTestNow();
    }

    public function test_invited_user_accepts_and_gets_the_invited_role(): void
    {
        [, $token] = $this->invite('invitee@example.com', 'editor');
        $invitee = User::factory()->create(['email' => 'Invitee@Example.com']);

        $this->actingAs($invitee)->get("/invitations/$token")->assertOk()->assertSee('Accept invitation');
        $this->actingAs($invitee)->post("/invitations/$token")->assertRedirect(route('projects.show', $this->project));

        $this->assertSame(Role::Editor, $this->project->roleFor($invitee));
        $this->assertNotNull(ProjectInvitation::first()->accepted_at);
    }

    public function test_invitation_cannot_be_used_twice(): void
    {
        [, $token] = $this->invite('invitee@example.com');
        $invitee = User::factory()->create(['email' => 'invitee@example.com']);
        $this->actingAs($invitee)->post("/invitations/$token");

        $this->actingAs($invitee)->post("/invitations/$token")->assertSessionHas('error');
        $this->assertSame(1, ProjectUser::where('project_id', $this->project->id)->where('user_id', $invitee->id)->count());
        $this->assertSame(1, AuditLog::where('event', 'member.invitation_accepted')->count());
    }

    public function test_account_with_a_different_email_cannot_accept(): void
    {
        [, $token] = $this->invite('invitee@example.com');
        $other = User::factory()->create();

        $this->actingAs($other)->get("/invitations/$token")->assertOk()->assertSee('different email address');
        $this->actingAs($other)->post("/invitations/$token")->assertSessionHas('error');
        $this->assertNull($this->project->roleFor($other));
        $this->assertNull(ProjectInvitation::first()->accepted_at);
    }

    public function test_expired_invitation_is_refused(): void
    {
        Carbon::setTestNow('2026-07-01 10:00:00');
        [, $token] = $this->invite('invitee@example.com');
        $invitee = User::factory()->create(['email' => 'invitee@example.com']);

        Carbon::setTestNow('2026-07-08 10:00:01');
        $this->actingAs($invitee)->post("/invitations/$token")->assertSessionHas('error');
        $this->actingAs($invitee)->get("/invitations/$token")->assertSee('invalid, expired or already used');
        $this->assertNull($this->project->roleFor($invitee));
        Carbon::setTestNow();
    }

    public function test_revoked_invitation_is_refused(): void
    {
        [$invitation, $token] = $this->invite('invitee@example.com');
        $this->actingAs($this->owner)->delete("/projects/{$this->project->id}/team/invitations/{$invitation->id}")->assertSessionHas('success');
        $invitee = User::factory()->create(['email' => 'invitee@example.com']);

        $this->actingAs($invitee)->post("/invitations/$token")->assertSessionHas('error');
        $this->assertNull($this->project->roleFor($invitee));
        $this->assertSame(1, AuditLog::where('event', 'member.invitation_revoked')->count());
    }

    public function test_unknown_token_is_refused(): void
    {
        $this->actingAs(User::factory()->create())->post('/invitations/does-not-exist')->assertSessionHas('error');
    }

    public function test_guest_is_sent_to_login_when_opening_an_invitation(): void
    {
        [, $token] = $this->invite('invitee@example.com');
        auth()->logout();

        $this->get("/invitations/$token")->assertRedirect('/login');
    }

    public function test_resend_issues_new_token_and_invalidates_old_one(): void
    {
        [$invitation, $oldToken] = $this->invite('invitee@example.com');
        Mail::fake();

        $this->actingAs($this->owner)->post("/projects/{$this->project->id}/team/invitations/{$invitation->id}/resend")->assertSessionHas('success');

        $newToken = null;
        Mail::assertSent(ProjectInvitationMail::class, function ($mail) use (&$newToken) {
            $newToken = basename(parse_url($mail->acceptUrl, PHP_URL_PATH));

            return true;
        });
        $invitee = User::factory()->create(['email' => 'invitee@example.com']);
        $this->actingAs($invitee)->post("/invitations/$oldToken")->assertSessionHas('error');
        $this->actingAs($invitee)->post("/invitations/$newToken")->assertSessionHasNoErrors();
        $this->assertNotNull($this->project->roleFor($invitee));
    }

    public function test_inviting_again_revokes_the_previous_pending_invitation(): void
    {
        [$first] = $this->invite('invitee@example.com', 'viewer');
        [$second] = $this->invite('invitee@example.com', 'editor');

        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertNull($second->fresh()->revoked_at);
        $this->assertSame(1, ProjectInvitation::pending()->count());
    }

    public function test_cannot_invite_existing_member_self_or_owner_role_or_bad_input(): void
    {
        $member = $this->userWithRole($this->project, Role::Viewer);
        $url = "/projects/{$this->project->id}/team/invitations";

        $this->actingAs($this->owner)->post($url, ['email' => $member->email, 'role' => 'editor'])->assertSessionHasErrors('email');
        $this->actingAs($this->owner)->post($url, ['email' => strtoupper($this->owner->email), 'role' => 'editor'])->assertSessionHasErrors('email');
        $this->actingAs($this->owner)->post($url, ['email' => 'a@example.com', 'role' => 'owner'])->assertSessionHasErrors('email');
        $this->actingAs($this->owner)->post($url, ['email' => 'not-an-email', 'role' => 'editor'])->assertSessionHasErrors('email');
        $this->actingAs($this->owner)->post($url, ['email' => 'a@example.com', 'role' => 'superuser'])->assertSessionHasErrors('role');
        $this->actingAs($this->owner)->post($url, ['email' => 'a@example.com'])->assertSessionHasErrors('role');
        $this->assertSame(0, ProjectInvitation::count());
    }

    public function test_invitation_sending_is_limited_to_twenty_per_hour(): void
    {
        Mail::fake();
        $url = "/projects/{$this->project->id}/team/invitations";

        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($this->owner)->post($url, ['email' => "p$i@example.com", 'role' => 'viewer'])->assertSessionHasNoErrors();
        }

        $this->actingAs($this->owner)->post($url, ['email' => 'p21@example.com', 'role' => 'viewer'])->assertStatus(429);
    }

    public function test_change_role_and_remove_member(): void
    {
        $member = $this->userWithRole($this->project, Role::Viewer);
        $membership = ProjectUser::where('user_id', $member->id)->first();

        $this->actingAs($this->owner)->patch("/projects/{$this->project->id}/team/members/{$membership->id}", ['role' => 'seo_manager'])
            ->assertSessionHas('success');
        $this->assertSame(Role::SeoManager, $this->project->roleFor($member));

        $this->actingAs($this->owner)->patch("/projects/{$this->project->id}/team/members/{$membership->id}", ['role' => 'bogus'])
            ->assertSessionHasErrors('role');

        $this->actingAs($this->owner)->delete("/projects/{$this->project->id}/team/members/{$membership->id}")->assertSessionHas('success');
        $this->assertNull($this->project->roleFor($member));
    }

    public function test_removed_member_loses_access_immediately(): void
    {
        $member = $this->userWithRole($this->project, Role::Editor);
        $this->actingAs($member)->get("/projects/{$this->project->id}")->assertOk();

        ProjectUser::where('user_id', $member->id)->delete();

        $this->actingAs($member)->get("/projects/{$this->project->id}")->assertNotFound();
    }

    public function test_demoted_member_loses_privileges_immediately(): void
    {
        $manager = $this->userWithRole($this->project, Role::SeoManager);
        $this->assertTrue($manager->can('approve', $this->project));

        ProjectUser::where('user_id', $manager->id)->update(['role' => 'viewer']);

        $this->assertFalse($manager->fresh()->can('approve', $this->project));
    }

    public function test_last_owner_cannot_be_demoted_or_removed_via_http(): void
    {
        $membership = ProjectUser::where('user_id', $this->owner->id)->first();

        $this->actingAs($this->owner)->patch("/projects/{$this->project->id}/team/members/{$membership->id}", ['role' => 'viewer'])
            ->assertSessionHas('error');
        $this->actingAs($this->owner)->delete("/projects/{$this->project->id}/team/members/{$membership->id}")->assertSessionHas('error');
        $this->actingAs($this->owner)->post("/projects/{$this->project->id}/leave")->assertSessionHas('error');

        $this->assertSame(Role::Owner, $this->project->roleFor($this->owner));
    }

    public function test_last_owner_protection_holds_in_the_service_layer(): void
    {
        $membership = ProjectUser::where('user_id', $this->owner->id)->first();

        $this->expectException(LastOwnerException::class);
        app(MembershipService::class)->changeRole($this->project, $membership, Role::Editor);
    }

    public function test_ownership_can_be_transferred_by_promoting_then_demoting(): void
    {
        $other = $this->userWithRole($this->project, Role::SeoManager);
        $ownerMembership = ProjectUser::where('user_id', $this->owner->id)->first();
        $otherMembership = ProjectUser::where('user_id', $other->id)->first();
        $url = "/projects/{$this->project->id}/team/members";

        $this->actingAs($this->owner)->patch("$url/{$otherMembership->id}", ['role' => 'owner'])->assertSessionHas('success');
        $this->actingAs($this->owner)->patch("$url/{$ownerMembership->id}", ['role' => 'viewer'])->assertSessionHas('success');

        $this->assertSame(Role::Owner, $this->project->roleFor($other));
        $this->assertSame(Role::Viewer, $this->project->roleFor($this->owner));
    }

    public function test_second_demotion_after_the_first_is_blocked(): void
    {
        $other = $this->userWithRole($this->project, Role::Editor);
        $service = app(MembershipService::class);
        $ownerM = ProjectUser::where('user_id', $this->owner->id)->first();
        $otherM = ProjectUser::where('user_id', $other->id)->first();
        $service->changeRole($this->project, $otherM, Role::Owner);

        $service->changeRole($this->project, $ownerM, Role::Editor);

        $this->expectException(LastOwnerException::class);
        $service->changeRole($this->project, $otherM->fresh(), Role::Editor);
    }

    public function test_non_owner_member_can_leave_project(): void
    {
        $member = $this->userWithRole($this->project, Role::Editor);

        $this->actingAs($member)->post("/projects/{$this->project->id}/leave")->assertRedirect('/projects');

        $this->assertNull($this->project->roleFor($member));
        $this->assertSame(1, AuditLog::where('event', 'member.left')->count());
    }

    public function test_account_deletion_is_blocked_for_sole_owner_of_shared_project(): void
    {
        $this->userWithRole($this->project, Role::Viewer);

        $this->actingAs($this->owner)->delete('/profile', ['password' => 'password'])->assertSessionHasErrors('password', errorBag: 'userDeletion');

        $this->assertNotNull(User::find($this->owner->id));
    }

    public function test_account_deletion_allowed_when_another_owner_exists_or_project_is_solo(): void
    {
        $solo = User::factory()->create();
        $soloProject = $this->createProject($solo);
        $this->actingAs($solo)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertNull(Project::find($soloProject->id));

        $second = $this->userWithRole($this->project, Role::Editor);
        ProjectUser::where('user_id', $second->id)->update(['role' => 'owner']);
        $this->actingAs($this->owner)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertNotNull(Project::find($this->project->id), 'shared project survives');
        $this->assertSame($second->id, Project::find($this->project->id)->owner_id);
    }

    public function test_invitation_service_rejects_resend_of_used_invitation(): void
    {
        [$invitation, $token] = $this->invite('invitee@example.com');
        $this->actingAs(User::factory()->create(['email' => 'invitee@example.com']))->post("/invitations/$token");

        $this->expectException(InvitationException::class);
        app(InvitationService::class)->resend($invitation->fresh());
    }

    public function test_team_page_lists_members_and_pending_invitations(): void
    {
        $this->invite('pending@example.com');
        $member = $this->userWithRole($this->project, Role::Editor);

        $this->actingAs($this->owner)->get("/projects/{$this->project->id}/team")
            ->assertOk()->assertSee($member->email)->assertSee('pending@example.com')->assertSee('Invite a team member');
    }
}
