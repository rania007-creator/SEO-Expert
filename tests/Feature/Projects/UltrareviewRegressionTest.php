<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Exceptions\LastOwnerException;
use App\Mail\ProjectInvitationMail;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Access\AccountService;
use App\Services\Access\InvitationService;
use App\Services\Access\MembershipService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Regression tests for the cloud code review of Module 1. */
class UltrareviewRegressionTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function membership(Project $project, User $user): ProjectUser
    {
        return ProjectUser::where('project_id', $project->id)->where('user_id', $user->id)->firstOrFail();
    }

    // --- owner_id must keep pointing at a current Owner ---------------------------------------------

    public function test_creator_leaving_after_promoting_another_owner_hands_over_owner_id(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $second = $this->userWithRole($project, Role::Editor);
        $service = app(MembershipService::class);
        $service->changeRole($project, $this->membership($project, $second), Role::Owner);

        $service->leave($project, $creator);

        $this->assertSame($second->id, $project->fresh()->owner_id);
        // The creator can register the same domain again: nothing dangling blocks them.
        $this->actingAs($creator)->post('/projects', ['name' => 'Again', 'website' => $project->domain, 'business_type' => 'blog'])
            ->assertSessionHasNoErrors();
    }

    public function test_removing_the_creator_hands_over_owner_id(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $second = $this->userWithRole($project, Role::SeoManager);
        $service = app(MembershipService::class);
        $service->changeRole($project, $this->membership($project, $second), Role::Owner);

        $service->remove($project, $this->membership($project, $creator));

        $this->assertSame($second->id, $project->fresh()->owner_id);
    }

    public function test_demoting_the_creator_hands_over_owner_id(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $second = $this->userWithRole($project, Role::Editor);
        $service = app(MembershipService::class);
        $service->changeRole($project, $this->membership($project, $second), Role::Owner);

        $service->changeRole($project, $this->membership($project, $creator), Role::Viewer);

        $this->assertSame($second->id, $project->fresh()->owner_id);
        $this->assertSame(Role::Viewer, $project->roleFor($creator));
    }

    public function test_handover_is_refused_when_every_remaining_owner_already_has_the_same_domain(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $second = $this->userWithRole($project, Role::Editor);
        // Unverified: since Module 2 a domain can be verified by only one project at a time.
        $this->createProject($second, verified: false, attributes: ['domain' => $project->domain, 'base_url' => $project->base_url]);
        $service = app(MembershipService::class);
        $service->changeRole($project, $this->membership($project, $second), Role::Owner);

        try {
            $service->leave($project, $creator);
            $this->fail('expected LastOwnerException');
        } catch (LastOwnerException $e) {
            $this->assertStringContainsString($project->domain, $e->getMessage());
        }

        $this->assertSame($creator->id, $project->fresh()->owner_id, 'nothing changed');
        $this->assertSame(Role::Owner, $project->roleFor($creator), 'membership kept (transaction rolled back)');
    }

    public function test_changing_a_non_creator_never_touches_owner_id(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $second = $this->userWithRole($project, Role::Editor);
        $service = app(MembershipService::class);
        $service->changeRole($project, $this->membership($project, $second), Role::Owner);

        $service->leave($project, $second);

        $this->assertSame($creator->id, $project->fresh()->owner_id);
    }

    // --- account deletion -----------------------------------------------------------------------------

    public function test_deleting_the_last_remaining_member_removes_the_project_instead_of_orphaning_it(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $second = $this->userWithRole($project, Role::Editor);
        $service = app(MembershipService::class);
        $service->changeRole($project, $this->membership($project, $second), Role::Owner);
        $service->leave($project, $creator); // second is now the only member and owner_id

        app(AccountService::class)->delete($second);

        $this->assertNull(Project::find($project->id));
        $this->assertSame(0, ProjectUser::where('project_id', $project->id)->count());
        $this->assertNull(User::find($second->id));
        $this->assertSame(1, AuditLog::where('event', 'project.deleted')->count());
    }

    public function test_account_deletion_with_a_domain_clash_is_refused_cleanly_without_a_500_or_partial_state(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $other = $this->userWithRole($project, Role::Editor);
        ProjectUser::where('user_id', $other->id)->update(['role' => 'owner']);
        // Unverified: since Module 2 a domain can be verified by only one project at a time.
        $this->createProject($other, verified: false, attributes: ['domain' => $project->domain, 'base_url' => $project->base_url]);
        // a second, unrelated project of the creator that would otherwise be handled first
        $solo = $this->createProject($creator);

        $this->actingAs($creator)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull(User::find($creator->id));
        $this->assertSame($creator->id, $project->fresh()->owner_id);
        $this->assertNotNull(Project::find($solo->id), 'rolled back: the solo project was not deleted');
    }

    public function test_account_deletion_hands_projects_to_the_remaining_owner(): void
    {
        [$project, $creator] = $this->projectWithRole(Role::Owner);
        $other = $this->userWithRole($project, Role::Editor);
        ProjectUser::where('user_id', $other->id)->update(['role' => 'owner']);

        $this->actingAs($creator)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertNull(User::find($creator->id));
        $this->assertSame($other->id, $project->fresh()->owner_id);
    }

    public function test_account_deletion_is_atomic_when_a_later_project_blocks_it(): void
    {
        $creator = User::factory()->create();
        $solo = $this->createProject($creator);                       // would be deleted
        $shared = $this->createProject($creator);                     // sole owner with another member -> blocks
        $this->userWithRole($shared, Role::Viewer);

        $this->actingAs($creator)->delete('/profile', ['password' => 'password'])->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull(Project::find($solo->id));
        $this->assertNotNull(User::find($creator->id));
    }

    // --- Markdown injection in invitation mail ---------------------------------------------------------

    public function test_project_name_cannot_inject_links_or_images_into_the_invitation_mail(): void
    {
        $owner = User::factory()->create();
        $name = 'Acme [Confirm your account](https://evil.example/login) ![x](https://evil.example/p.png)';
        $project = $this->createProject($owner, attributes: ['name' => $name]);
        $invitation = ProjectInvitation::create([
            'project_id' => $project->id, 'email' => 'v@example.com', 'role' => 'viewer',
            'token_hash' => 'h', 'expires_at' => now()->addDay(),
        ]);

        $html = (new ProjectInvitationMail($project, $invitation, 'https://app.example/invitations/abc'))->render();

        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringNotContainsString('src="https://evil.example', $html);
        $this->assertStringContainsString('https://app.example/invitations/abc', $html, 'the real accept link is present');
    }

    // --- invitation delivery failure --------------------------------------------------------------------

    public function test_failed_mail_delivery_keeps_the_previous_link_working_on_resend(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner);
        $this->actingAs($owner);
        Mail::fake();
        $invitation = app(InvitationService::class)->invite($project, 'p@example.com', Role::Viewer, $owner);
        $oldHash = $invitation->token_hash;

        Mail::shouldReceive('to')->andReturnSelf();
        Mail::shouldReceive('send')->andThrow(new \RuntimeException('smtp down'));

        $this->post("/projects/{$project->id}/team/invitations/{$invitation->id}/resend")->assertSessionHas('error');

        $this->assertSame($oldHash, $invitation->fresh()->token_hash, 'token rolled back with the failed send');
    }

    public function test_failed_mail_delivery_on_invite_leaves_no_revoked_or_phantom_invitation(): void
    {
        [$project, $owner] = $this->projectWithRole(Role::Owner);
        $this->actingAs($owner);
        Mail::fake();
        $first = app(InvitationService::class)->invite($project, 'p@example.com', Role::Viewer, $owner);

        Mail::shouldReceive('to')->andReturnSelf();
        Mail::shouldReceive('send')->andThrow(new \RuntimeException('smtp down'));
        $this->post("/projects/{$project->id}/team/invitations", ['email' => 'p@example.com', 'role' => 'editor'])
            ->assertSessionHasErrors('email');

        $this->assertNull($first->fresh()->revoked_at, 'the earlier pending invitation still works');
        $this->assertSame(1, ProjectInvitation::count());
        $this->assertSame(1, AuditLog::where('event', 'member.invited')->count(), 'no audit row for the failed send');
    }

    // --- audit robustness -------------------------------------------------------------------------------

    public function test_login_with_an_invalid_utf8_user_agent_still_works_and_is_audited(): void
    {
        $user = User::factory()->create();

        $this->withHeader('User-Agent', "Mozilla/5.0 caf\xE9 bot")
            ->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

        $row = AuditLog::where('event', 'user.login')->sole();
        $this->assertTrue(mb_check_encoding($row->user_agent, 'UTF-8'));
        $this->assertStringContainsString('Mozilla/5.0 caf', $row->user_agent);
    }

    public function test_a_failing_audit_write_does_not_break_login_logout_or_registration(): void
    {
        $user = User::factory()->create();
        AuditLog::creating(fn () => throw new \RuntimeException('audit store unavailable'));

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        $this->post('/register', [
            'name' => 'New', 'email' => 'new@example.com', 'password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1',
        ])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
    }

    // --- login throttle ---------------------------------------------------------------------------------

    public function test_successful_logins_do_not_count_towards_the_login_limit(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 8; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
            $this->post('/logout');
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_lockout_returns_429_with_retry_after_and_fires_the_lockout_event(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        Event::fake([Lockout::class]);

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);

        $response->assertStatus(429);
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        Event::assertDispatched(Lockout::class);
    }
}
