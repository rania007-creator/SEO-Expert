<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Page;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use App\Services\Ai\RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** M8.10: editing the advice text (roles, validation, original kept, audit) and evidence that links only to real records. */
class AdviceAndEvidenceTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    private function url(Project $p, string $path = ''): string
    {
        return "/projects/{$p->id}/recommendations{$path}";
    }

    /** @return array{0: Project, 1: Recommendation} */
    private function seeded(): array
    {
        [$project] = $this->projectWithIssues();
        app(RecommendationService::class)->run($project);   // no model in the test environment's default: rule-based advice

        return [$project, Recommendation::query()->where('project_id', $project->id)->firstOrFail()];
    }

    public function test_an_editor_rewrites_the_advice_the_original_is_kept_and_the_audit_log_records_both_texts(): void
    {
        [$project, $rec] = $this->seeded();
        $before = ['recommendation' => $rec->recommendation, 'steps' => $rec->steps];
        $editor = $this->userWithRole($project, Role::Editor);

        $res = $this->actingAs($editor)->patchJson($this->url($project, "/{$rec->id}/advice"), ['recommendation' => 'Write a <b>unique</b> description for each product page.', 'steps' => ['Open the page.', 'Write 140 characters.']])->assertOk();

        $row = collect($res->json('recommendations'))->firstWhere('id', $rec->id);
        $this->assertTrue($row['edited']);
        $this->assertSame('Write a unique description for each product page.', $row['advice']);   // tags stripped
        $this->assertSame(['Open the page.', 'Write 140 characters.'], $row['steps']);
        $this->assertEquals($before, $rec->fresh()->advice_original);
        $this->assertSame($editor->id, $rec->fresh()->edited_by);
        // Priority, risk, evidence and the suggested value are untouched.
        $this->assertSame($rec->priority, $rec->fresh()->priority);
        $this->assertSame($rec->evidence, $rec->fresh()->evidence);
        $log = AuditLog::query()->where('event', 'recommendation.advice_edited')->where('project_id', $project->id)->sole();
        $this->assertSame($before['recommendation'], $log->old_values['recommendation']);
        $this->assertSame('Write a unique description for each product page.', $log->new_values['recommendation']);

        // A second edit keeps the FIRST original, not the first edit.
        $this->actingAs($editor)->patchJson($this->url($project, "/{$rec->id}/advice"), ['recommendation' => 'Second version of the advice.'])->assertOk();
        $this->assertEquals($before, $rec->fresh()->advice_original);
        $this->assertSame(2, AuditLog::query()->where('event', 'recommendation.advice_edited')->count());
    }

    public function test_restore_brings_back_the_original_and_is_audited(): void
    {
        [$project, $rec] = $this->seeded();
        $original = ['recommendation' => $rec->recommendation, 'steps' => $rec->steps];
        $owner = $project->owner;
        $this->actingAs($owner)->patchJson($this->url($project, "/{$rec->id}/advice"), ['recommendation' => 'A completely different text.'])->assertOk();

        $this->actingAs($owner)->patchJson($this->url($project, "/{$rec->id}/advice"), ['restore' => true])->assertOk();

        $fresh = $rec->fresh();
        $this->assertEquals($original, ['recommendation' => $fresh->recommendation, 'steps' => $fresh->steps]);
        $this->assertNull($fresh->advice_original);
        $this->assertNull($fresh->edited_at);
        $this->assertSame(1, AuditLog::query()->where('event', 'recommendation.advice_restored')->count());
        $this->actingAs($owner)->patchJson($this->url($project, "/{$rec->id}/advice"), ['restore' => true])->assertStatus(422);   // nothing left to restore
    }

    public function test_viewers_and_outsiders_cannot_edit_and_another_projects_id_is_a_404(): void
    {
        [$project, $rec] = $this->seeded();
        $body = ['recommendation' => 'Try to change the advice text.'];

        $this->actingAs($this->userWithRole($project, Role::Viewer))->patchJson($this->url($project, "/{$rec->id}/advice"), $body)->assertForbidden();
        $this->actingAs(User::factory()->create())->patchJson($this->url($project, "/{$rec->id}/advice"), $body)->assertNotFound();   // a non-member does not even learn the project exists
        $this->app['auth']->forgetGuards();
        $this->patchJson($this->url($project, "/{$rec->id}/advice"), $body)->assertUnauthorized();
        $other = $this->createProject();
        $this->actingAs($other->owner)->patchJson($this->url($other, "/{$rec->id}/advice"), $body)->assertNotFound();
        $this->assertNull($rec->fresh()->edited_at);
        $this->assertSame(0, AuditLog::query()->where('event', 'recommendation.advice_edited')->count());
    }

    public function test_input_is_validated_on_the_server(): void
    {
        [$project, $rec] = $this->seeded();
        $owner = $project->owner;
        $send = fn (array $b) => $this->actingAs($owner)->patchJson($this->url($project, "/{$rec->id}/advice"), $b);

        $send([])->assertStatus(422)->assertJsonValidationErrors('recommendation');
        $send(['recommendation' => 'short'])->assertStatus(422)->assertJsonValidationErrors('recommendation');
        $send(['recommendation' => str_repeat('a', 1501)])->assertStatus(422)->assertJsonValidationErrors('recommendation');
        $send(['recommendation' => 'A valid advice text.', 'steps' => array_fill(0, 9, 'Step number')])->assertStatus(422)->assertJsonValidationErrors('steps');
        $send(['recommendation' => 'A valid advice text.', 'steps' => ['ok']])->assertStatus(422)->assertJsonValidationErrors('steps.0');
        $send(['recommendation' => '<script></script>'])->assertStatus(422);   // nothing left after stripping tags
        $send(['recommendation' => ['x']])->assertStatus(422);
        $this->assertNull($rec->fresh()->edited_at);
    }

    public function test_regenerating_replaces_an_edited_advice_and_clears_the_edit_marks(): void
    {
        [$project, $rec] = $this->seeded();
        $this->actingAs($project->owner)->patchJson($this->url($project, "/{$rec->id}/advice"), ['recommendation' => 'My own wording of the advice.'])->assertOk();

        app(RecommendationService::class)->run($project, null, $rec->subject_hash, true);

        $this->assertNull($rec->fresh()->advice_original);
        $this->assertNull($rec->fresh()->edited_at);
        $this->assertNotSame('My own wording of the advice.', $rec->fresh()->recommendation);
    }

    public function test_evidence_links_only_to_records_that_exist_in_this_project(): void
    {
        [$project, $crawl] = $this->projectWithIssues();
        app(RecommendationService::class)->run($project);
        $rec = Recommendation::query()->where('project_id', $project->id)->firstOrFail();
        $page = Page::query()->where('crawl_id', $crawl->id)->orderBy('id')->first();
        // The stored evidence names a real crawled page, a made-up one, and plain text.
        $rec->update(['page_id' => $page->id, 'evidence' => [$page->url.' — no description', 'https://example-shop.com/does-not-exist — no description', '2 pages affected (rule META_MISSING)']]);

        $row = collect($this->actingAs($project->owner)->getJson($this->url($project, '/data'))->json('recommendations'))->firstWhere('id', $rec->id);

        $this->assertSame(route('crawls.pages.show', [$project, $crawl->id, $page->id]), $row['evidence_items'][0]['href']);
        $this->assertNull($row['evidence_items'][1]['href'], 'an address that is not in the crawl must stay plain text');
        $this->assertNull($row['evidence_items'][2]['href']);
        $this->assertSame($page->url.' — no description', $row['evidence_items'][0]['text']);
        $hrefs = array_column($row['sources'], 'href');
        $this->assertContains(route('crawls.pages.show', [$project, $crawl->id, $page->id]), $hrefs);
        $this->assertContains(route('audit.rule', [$project, 'META_MISSING']), $hrefs);
        foreach ($hrefs as $h) {
            $this->assertStringStartsWith(url('/projects/'.$project->id), $h);
        }
    }

    public function test_a_source_that_belongs_to_another_project_or_is_gone_is_not_linked(): void
    {
        [$project] = $this->projectWithIssues();
        app(RecommendationService::class)->run($project);
        $rec = Recommendation::query()->where('project_id', $project->id)->firstOrFail();
        [, $foreignCrawl] = $this->projectWithIssues('other-shop.com');
        $foreignPage = Page::query()->where('crawl_id', $foreignCrawl->id)->first();
        $rec->update(['page_id' => $foreignPage->id, 'issue_id' => 999999, 'opportunity_id' => 999999, 'content_gap_id' => 999999, 'keyword_gap_id' => null]);

        $row = collect($this->actingAs($project->owner)->getJson($this->url($project, '/data'))->json('recommendations'))->firstWhere('id', $rec->id);

        $this->assertSame([], $row['sources']);
    }
}
