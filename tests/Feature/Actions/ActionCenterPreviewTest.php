<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 9 static frontend preview: the page renders sample data for members and is not reachable otherwise. */
class ActionCenterPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_preview_with_sample_data_notice(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}/actions")
            ->assertOk()
            ->assertSee('Static preview: sample data, nothing is applied to any website')
            ->assertSee('actionCenter', false)
            ->assertSee('Approval rules')
            ->assertSee('example-shop.com');
    }

    public function test_sidebar_links_to_the_action_center(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/keywords")
            ->assertOk()->assertSee("/projects/{$project->id}/actions", false)->assertSee('Action Center');
    }

    public function test_non_member_and_guest_cannot_open_it(): void
    {
        $project = $this->createProject();

        $this->actingAs(User::factory()->create())->get("/projects/{$project->id}/actions")->assertNotFound();
        auth()->logout();
        $this->get("/projects/{$project->id}/actions")->assertRedirect('/login');
    }

    public function test_entry_page_redirects_a_member_with_one_project(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get('/actions')->assertRedirect("/projects/{$project->id}/actions");
    }

    public function test_entry_page_shows_an_empty_state_without_projects(): void
    {
        $this->actingAs(User::factory()->create())->get('/actions')->assertOk()->assertSee('You don&#039;t have access to any projects yet.', false);
    }

    public function test_preview_is_read_only(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/actions")->assertStatus(405);
    }

    public function test_sample_data_file_has_the_documented_shape(): void
    {
        $ac = require resource_path('views/actions/mock.php');

        $this->assertNotEmpty($ac['actions']);
        foreach (['id', 'title', 'type', 'status', 'priority', 'risk', 'page', 'element', 'assignee', 'ai', 'manual', 'current', 'proposed', 'reason', 'evidence', 'created', 'history', 'comments'] as $key) {
            $this->assertArrayHasKey($key, $ac['actions'][0]);
        }
        $ids = array_column($ac['actions'], 'id');
        $this->assertSame($ids, array_unique($ids));
        foreach ($ac['actions'] as $a) {
            $this->assertArrayHasKey($a['status'], $ac['statuses']);
            $this->assertArrayHasKey($a['type'], $ac['types']);
            $this->assertArrayHasKey($a['priority'], $ac['priorities']);
            // The risk comes from the fixed type map, never from the data itself.
            $this->assertSame($ac['types'][$a['type']]['risk'], $a['risk']);
            $this->assertNotEmpty($a['history']);
            $this->assertSame($a['status'], end($a['history'])['status']);
            if ($a['status'] === 'scheduled') {
                $this->assertNotNull($a['scheduled_at']);
            }
        }
        $this->assertSame(array_keys($ac['statuses']), array_values(array_unique(array_merge(array_keys($ac['statuses']), array_column($ac['actions'], 'status')))));
        $this->assertContains('high', array_column($ac['actions'], 'risk'));
        $this->assertNotEmpty(array_filter($ac['actions'], fn ($a) => $a['manual']));
    }
}
