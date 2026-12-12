<?php

declare(strict_types=1);

namespace Tests\Feature\Keywords;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 6 static frontend preview: the page renders sample data for members and is not reachable otherwise. */
class KeywordsPreviewTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    public function test_member_sees_the_preview_with_sample_data_notice(): void
    {
        $project = $this->createProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $this->actingAs($viewer)->get("/projects/{$project->id}/keywords")
            ->assertOk()
            ->assertSee('Static preview: sample data, not connected to the backend')
            ->assertSee('keywordsModule', false);
    }

    public function test_sidebar_links_to_the_keywords_page(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/keywords")
            ->assertOk()->assertSee("/projects/{$project->id}/keywords", false);
    }

    public function test_non_member_and_guest_cannot_open_it(): void
    {
        $project = $this->createProject();

        $this->actingAs(User::factory()->create())->get("/projects/{$project->id}/keywords")->assertNotFound();
        auth()->logout();
        $this->get("/projects/{$project->id}/keywords")->assertRedirect('/login');
    }

    public function test_sample_data_file_has_the_documented_shape(): void
    {
        $kw = require resource_path('views/keywords/mock.php');

        $this->assertNotEmpty($kw['keywords']);
        $this->assertEqualsCanonicalizing(['quick_win', 'low_ctr', 'declining', 'rising', 'cannibalization'], array_values(array_unique(array_column($kw['opportunities'], 'type'))));
        foreach (['id', 'query', 'intent', 'position', 'clicks', 'impressions', 'url', 'positions', 'clicks_daily'] as $key) {
            $this->assertArrayHasKey($key, $kw['keywords'][0]);
        }
    }
}
