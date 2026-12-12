<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 8 static frontend preview: the page renders sample data for members and is not reachable otherwise. */
class RecommendationsPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_preview_with_sample_data_notice(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}/recommendations")
            ->assertOk()
            ->assertSee('Static preview: sample data, no AI was called')
            ->assertSee('aiModule', false)
            ->assertSee('Content assistant')
            ->assertSee('example-shop.com');
    }

    public function test_sidebar_links_to_the_ai_assistant_page(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/keywords")
            ->assertOk()->assertSee("/projects/{$project->id}/recommendations", false)->assertSee('AI Assistant');
    }

    public function test_non_member_and_guest_cannot_open_it(): void
    {
        $project = $this->createProject();

        $this->actingAs(User::factory()->create())->get("/projects/{$project->id}/recommendations")->assertNotFound();
        auth()->logout();
        $this->get("/projects/{$project->id}/recommendations")->assertRedirect('/login');
    }

    public function test_entry_page_redirects_a_member_with_one_project(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get('/recommendations')->assertRedirect("/projects/{$project->id}/recommendations");
    }

    public function test_entry_page_shows_an_empty_state_without_projects(): void
    {
        $this->actingAs(User::factory()->create())->get('/recommendations')->assertOk()->assertSee('You don&#039;t have access to any projects yet.', false);
    }

    public function test_sample_data_file_has_the_documented_shape(): void
    {
        $ai = require resource_path('views/recommendations/mock.php');

        $this->assertNotEmpty($ai['recommendations']);
        $this->assertLessThanOrEqual($ai['meta']['monthly_limit'], $ai['meta']['used']);
        foreach (['id', 'title', 'category', 'priority', 'impact', 'effort', 'confidence', 'status', 'source', 'url', 'problem', 'why', 'steps', 'evidence', 'ai', 'created'] as $key) {
            $this->assertArrayHasKey($key, $ai['recommendations'][0]);
        }
        foreach ($ai['recommendations'] as $r) {
            $this->assertArrayHasKey($r['category'], $ai['categories']);
            $this->assertArrayHasKey($r['source'], $ai['sources']);
            $this->assertArrayHasKey($r['priority'], $ai['priorities']);
            $this->assertArrayHasKey($r['status'], $ai['statuses']);
            $this->assertArrayHasKey($r['impact'], $ai['levels']);
            $this->assertArrayHasKey($r['effort'], $ai['levels']);
            $this->assertNotEmpty($r['steps']);
            $this->assertNotEmpty($r['evidence']);
        }
        foreach (['id', 'source_url', 'source_title', 'target_url', 'target_title', 'anchor', 'reason', 'relevance', 'status'] as $key) {
            $this->assertArrayHasKey($key, $ai['links'][0]);
        }
        foreach ($ai['intents'] as $i) {
            $this->assertArrayHasKey($i['rule'], $ai['intent_labels']);
            $this->assertArrayHasKey($i['ai'], $ai['intent_labels']);
        }
        $this->assertSame(count($ai['usage']['weeks']), count($ai['usage']['requests']));
    }
}
