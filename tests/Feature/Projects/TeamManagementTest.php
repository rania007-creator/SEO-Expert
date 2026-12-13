<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Exceptions\InvitationException;
use App\Exceptions\LastOwnerException;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Access\InvitationService;
use App\Services\Access\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
        $response = $this->actingAs($this->owner)->post("/projects/{$this->project->id}/team/invitations", ['email' => $email, 'role' => $role])
            ->assertSessionHasNoErrors()->assertSessionHas('invitation_link');
        $token = basename(parse_url(session('invitation_link.url'), PHP_URL_PATH));

        return [ProjectInvitation::where('email', mb_strtolower($email))->latest('id')->firstOrFail(), $token];
    }

    public function test_invite_shows_link_stores_hashed_single_use_token_for_seven_days(): void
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

    public function test_guest_sees_the_registration_form_when_opening_an_invitation(): void
    {
        [, $token] = $this->invite('invitee@example.com');
        auth()->logout();

        $this->get("/invitations/$token")->assertOk()->assertSee('Confirm Password')->assertSee('invitee@example.com');
    }

    public function test_resend_issues_new_token_and_invalidates_old_one(): void
    {
        [$invitation, $oldToken] = $this->invite('invitee@example.com');

        $this->actingAs($this->owner)->post("/projects/{$this->project->id}/team/invitations/{$invitation->id}/resend")
            ->assertSessionHas('success')->assertSessionHas('invitation_link');
        $newToken = basename(parse_url(session('invitation_link.url'), PHP_URL_PATH));
        $this->assertNotSame($oldToken, $newToken);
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

    // --- manual invitation link: Workflow A -------------------------------------------------------------

    public function test_team_page_shows_the_link_modal_once_after_inviting(): void
    {
        $this->actingAs($this->owner)->post("/projects/{$this->project->id}/team/invitations", ['email' => 'new@example.com', 'role' => 'editor']);
        $url = session('invitation_link.url');

        $this->actingAs($this->owner)->get("/projects/{$this->project->id}/team")
            ->assertOk()->assertSee('Email service is not connected yet. Therefore, this invitation link has been generated for manual sharing.', false)
            ->assertSee($url, false)->assertSee('Copy link')->assertSee('Close');
        $this->actingAs($this->owner)->get("/projects/{$this->project->id}/team")->assertDontSee($url, false);
    }

    public function test_guest_registers_through_the_link_joins_with_the_assigned_role_and_can_log_in(): void
    {
        [, $token] = $this->invite('New.Member@Example.com', 'seo_manager');
        auth()->logout();

        $this->get("/invitations/$token")->assertOk()->assertSee('new.member@example.com')->assertSee('Password');
        $this->post("/invitations/$token", ['password' => 'Str0ngPassw0rd!', 'password_confirmation' => 'Str0ngPassw0rd!'])
            ->assertRedirect(route('projects.show', $this->project));

        $user = User::where('email', 'new.member@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(Role::SeoManager, $this->project->roleFor($user));
        $this->assertSame('approved', $user->approval_status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse((bool) $user->is_super_admin);
        $this->assertNotNull(ProjectInvitation::first()->accepted_at);

        auth()->logout();
        $this->post('/login', ['email' => 'new.member@example.com', 'password' => 'Str0ngPassw0rd!'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
    }

    public function test_link_registration_rejects_weak_or_mismatched_passwords_and_ignores_posted_email_and_role(): void
    {
        [, $token] = $this->invite('invitee@example.com', 'viewer');
        auth()->logout();

        $this->post("/invitations/$token", ['password' => 'Str0ngPassw0rd!', 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
        $this->post("/invitations/$token", ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->assertSame(0, User::where('email', 'invitee@example.com')->count());

        $this->post("/invitations/$token", ['password' => 'Str0ngPassw0rd!', 'password_confirmation' => 'Str0ngPassw0rd!',
            'email' => 'attacker@example.com', 'role' => 'owner', 'name' => 'Evil']);
        $this->assertSame(0, User::where('email', 'attacker@example.com')->count());
        $this->assertSame(Role::Viewer, $this->project->roleFor(User::where('email', 'invitee@example.com')->firstOrFail()));
    }

    public function test_link_registration_fails_for_used_expired_revoked_and_unknown_links(): void
    {
        $body = ['password' => 'Str0ngPassw0rd!', 'password_confirmation' => 'Str0ngPassw0rd!'];

        [, $used] = $this->invite('used@example.com');
        auth()->logout();
        $this->post("/invitations/$used", $body)->assertRedirect(route('projects.show', $this->project));
        auth()->logout();
        $this->post("/invitations/$used", $body)->assertSessionHas('error');
        $this->get("/invitations/$used")->assertSee('invalid, expired or already used');
        $this->assertSame(1, User::where('email', 'used@example.com')->count());

        Carbon::setTestNow('2026-07-01 10:00:00');
        [, $expired] = $this->invite('expired@example.com');
        auth()->logout();
        Carbon::setTestNow('2026-07-08 10:00:01');
        $this->post("/invitations/$expired", $body)->assertSessionHas('error');
        $this->get("/invitations/$expired")->assertSee('invalid, expired or already used');
        Carbon::setTestNow();

        [$inv, $revoked] = $this->invite('revoked@example.com');
        $this->actingAs($this->owner)->delete("/projects/{$this->project->id}/team/invitations/{$inv->id}");
        auth()->logout();
        $this->post("/invitations/$revoked", $body)->assertSessionHas('error');

        $this->post('/invitations/does-not-exist', $body)->assertSessionHas('error');
        $this->assertSame(0, User::whereIn('email', ['expired@example.com', 'revoked@example.com'])->count());
    }

    public function test_existing_account_must_sign_in_instead_of_registering_through_the_link(): void
    {
        [, $token] = $this->invite('existing@example.com');
        $existing = User::factory()->create(['email' => 'existing@example.com']);
        auth()->logout();

        $this->get("/invitations/$token")->assertOk()->assertSee('already exists')->assertDontSee('Confirm Password');
        $this->post("/invitations/$token", ['password' => 'Str0ngPassw0rd!', 'password_confirmation' => 'Str0ngPassw0rd!'])->assertSessionHas('error');
        $this->assertGuest();
        $this->assertNull($this->project->roleFor($existing));
    }

    public function test_only_the_owner_gets_the_link_and_it_is_not_in_the_pending_list(): void
    {
        $editor = $this->userWithRole($this->project, Role::Editor);
        $this->actingAs($editor)->post("/projects/{$this->project->id}/team/invitations", ['email' => 'x@example.com', 'role' => 'viewer'])->assertForbidden();
        $this->assertSame(0, ProjectInvitation::count());

        [, $token] = $this->invite('y@example.com');
        $this->actingAs($this->owner)->get("/projects/{$this->project->id}/team")->assertSee($token, false); // the one-time modal
        $this->actingAs($this->owner)->get("/projects/{$this->project->id}/team")->assertDontSee($token, false)->assertSee('y@example.com');
    }
}
