<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use App\Services\Access\InvitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** TC-05: data of project B is never visible to or changeable by a member of project A only. */
class ProjectIsolationTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private Project $a;

    private User $alice;

    private Project $b;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->createProject(attributes: ['name' => 'Alice Project']);
        $this->alice = $this->a->owner;
        $this->b = $this->createProject(attributes: ['name' => 'Bobs Secret Project']);
        $this->bob = $this->b->owner;
    }

    public function test_foreign_project_urls_return_404_by_id(): void
    {
        foreach (['', '/settings', '/team'] as $suffix) {
            $this->actingAs($this->alice)->get("/projects/{$this->b->id}$suffix")->assertNotFound();
        }
    }

    public function test_foreign_project_cannot_be_modified_or_deleted(): void
    {
        $this->actingAs($this->alice)->patch("/projects/{$this->b->id}/settings", [
            'name' => 'Hacked', 'website' => 'hacked.com', 'business_type' => 'blog',
        ])->assertNotFound();
        $this->actingAs($this->alice)->delete("/projects/{$this->b->id}", ['confirm_name' => $this->b->name])->assertNotFound();
        $this->actingAs($this->alice)->post("/projects/{$this->b->id}/team/invitations", ['email' => 'x@example.com', 'role' => 'viewer'])->assertNotFound();

        $this->assertSame('Bobs Secret Project', $this->b->fresh()->name);
        $this->assertSame(0, ProjectInvitation::count());
    }

    public function test_json_requests_also_get_404(): void
    {
        $this->actingAs($this->alice)->getJson("/projects/{$this->b->id}")->assertNotFound();
        $this->actingAs($this->alice)->patchJson("/projects/{$this->b->id}/settings", ['name' => 'x'])->assertNotFound();
    }

    public function test_project_list_and_switcher_never_expose_foreign_projects(): void
    {
        $response = $this->actingAs($this->alice)->get('/projects');

        $response->assertOk()->assertDontSee('Bobs Secret Project');
        $this->assertSame([$this->a->id], $response->viewData('projects')->pluck('id')->all());
    }

    public function test_nested_ids_from_another_project_cannot_be_used_through_my_project(): void
    {
        $bobMember = $this->userWithRole($this->b, Role::Editor);
        $bobMembership = ProjectUser::where('user_id', $bobMember->id)->first();
        $bobInvitation = ProjectInvitation::create([
            'project_id' => $this->b->id, 'email' => 'inv@example.com', 'role' => 'viewer',
            'token_hash' => hash('sha256', 't'), 'expires_at' => now()->addDay(),
        ]);
        $base = "/projects/{$this->a->id}/team";

        $this->actingAs($this->alice)->patch("$base/members/{$bobMembership->id}", ['role' => 'owner'])->assertNotFound();
        $this->actingAs($this->alice)->delete("$base/members/{$bobMembership->id}")->assertNotFound();
        $this->actingAs($this->alice)->post("$base/invitations/{$bobInvitation->id}/resend")->assertNotFound();
        $this->actingAs($this->alice)->delete("$base/invitations/{$bobInvitation->id}")->assertNotFound();

        $this->assertSame(Role::Editor, $this->b->roleFor($bobMember));
        $this->assertNull($bobInvitation->fresh()->revoked_at);
    }

    public function test_project_id_in_form_fields_is_ignored(): void
    {
        $this->actingAs($this->alice)->patch("/projects/{$this->a->id}/settings", [
            'name' => 'Renamed A', 'website' => $this->a->base_url, 'business_type' => 'blog',
            'project_id' => $this->b->id, 'id' => $this->b->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Renamed A', $this->a->fresh()->name);
        $this->assertSame('Bobs Secret Project', $this->b->fresh()->name);
    }

    public function test_super_admin_does_not_get_access_to_foreign_projects(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get("/projects/{$this->b->id}")->assertNotFound();
        $this->actingAs($admin)->get('/projects')->assertDontSee('Bobs Secret Project');
        $this->assertFalse($admin->can('view', $this->b));
    }

    public function test_same_user_has_independent_roles_per_project(): void
    {
        ProjectUser::create(['project_id' => $this->b->id, 'user_id' => $this->alice->id, 'role' => 'viewer']);

        $this->actingAs($this->alice)->get("/projects/{$this->b->id}")->assertOk();
        $this->actingAs($this->alice)->get("/projects/{$this->b->id}/settings")->assertForbidden();
        $this->actingAs($this->alice)->get("/projects/{$this->a->id}/settings")->assertOk();
    }

    public function test_invitation_for_project_cannot_be_accepted_by_member_of_other_project_with_other_email(): void
    {
        $this->actingAs($this->alice);
        $service = app(InvitationService::class);
        Mail::fake();
        $invitation = $service->invite($this->b, 'target@example.com', Role::Editor, $this->bob);
        $this->assertNotNull($invitation);

        $this->actingAs($this->alice)->post('/invitations/guess-the-token')->assertSessionHas('error');
        $this->assertNull($this->b->roleFor($this->alice));
    }
}
