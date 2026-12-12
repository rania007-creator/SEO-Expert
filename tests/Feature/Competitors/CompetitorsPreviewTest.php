<?php

declare(strict_types=1);

namespace Tests\Feature\Competitors;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 7 static frontend preview: the page renders sample data for members and is not reachable otherwise. */
class CompetitorsPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_preview_with_sample_data_notice(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}/competitors")
            ->assertOk()
            ->assertSee('Static preview: sample data, not connected to the backend')
            ->assertSee('competitorsModule', false)
            ->assertSee('TrailForge');
    }

    public function test_sidebar_links_to_the_competitors_page(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/keywords")
            ->assertOk()->assertSee("/projects/{$project->id}/competitors", false)->assertSee('Competitors &amp; Gaps', false);
    }

    public function test_non_member_and_guest_cannot_open_it(): void
    {
        $project = $this->createProject();

        $this->actingAs(User::factory()->create())->get("/projects/{$project->id}/competitors")->assertNotFound();
        auth()->logout();
        $this->get("/projects/{$project->id}/competitors")->assertRedirect('/login');
    }

    public function test_entry_page_redirects_a_member_with_one_project(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get('/competitors')->assertRedirect("/projects/{$project->id}/competitors");
    }

    public function test_entry_page_shows_an_empty_state_without_projects(): void
    {
        $this->actingAs(User::factory()->create())->get('/competitors')->assertOk()->assertSee('You don&#039;t have access to any projects yet.', false);
    }

    public function test_sample_data_file_has_the_documented_shape(): void
    {
        $cp = require resource_path('views/competitors/mock.php');

        $this->assertNotEmpty($cp['competitors']);
        $this->assertLessThanOrEqual($cp['meta']['plan_limit'], count($cp['competitors']));
        foreach (['id', 'name', 'domain', 'source', 'status', 'crawl', 'pages_found', 'keywords_found', 'topics', 'pages'] as $key) {
            $this->assertArrayHasKey($key, $cp['competitors'][0]);
        }
        foreach (['id', 'keyword', 'intent', 'volume', 'difficulty', 'cluster', 'our_position', 'competitors', 'score', 'status'] as $key) {
            $this->assertArrayHasKey($key, $cp['keyword_gaps'][0]);
        }
        foreach (['id', 'topic', 'intent', 'cluster', 'competitors', 'content_type', 'action', 'similarity', 'title', 'slug', 'missing', 'score', 'status'] as $key) {
            $this->assertArrayHasKey($key, $cp['content_gaps'][0]);
        }
        $ids = array_column($cp['competitors'], 'id');
        $clusters = array_column($cp['clusters'], 'key');
        foreach ($cp['content_gaps'] as $gap) {
            $this->assertContains($gap['cluster'], $clusters);
            $this->assertContains($gap['action'], array_keys($cp['actions']));
            $this->assertContains($gap['content_type'], array_keys($cp['content_types']));
            $this->assertSame([], array_diff($gap['competitors'], $ids));
        }
        foreach ($cp['keyword_gaps'] as $gap) {
            $this->assertContains($gap['cluster'], $clusters);
            $this->assertSame([], array_diff(array_column($gap['competitors'], 'id'), $ids));
        }
    }
}
