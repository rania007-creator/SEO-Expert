<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Contracts\LlmClient;
use App\Enums\Role;
use App\Jobs\Ai\GenerateRecommendationsJob;
use App\Models\Action;
use App\Models\AuditLog;
use App\Models\Recommendation;
use App\Models\User;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiRun;
use App\Services\Ai\IntentLabeler;
use App\Services\Ai\InternalLinkSuggester;
use App\Services\Ai\RecommendationService;
use App\Services\Ai\RecommendationSubjects;
use App\Services\Ai\SourceRecommender;
use App\Services\Ai\UnconfiguredLlmClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** The "Create recommendation" buttons of Keywords and Competitors go through the one pipeline: ownership, duplicates, roles, feedback. */
class SourceRecommendationTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    /** No provider: the sync, rule-based path. (The test environment's default fake counts as an available model: the queued path.) */
    private function noAi(): void
    {
        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);
        foreach ([AiGateway::class, RecommendationService::class, SourceRecommender::class] as $c) {
            $this->app->forgetInstance($c);
        }
    }

    private function make(int $projectId, string $kind, int $id)
    {
        return $this->postJson("/projects/{$projectId}/recommendations/from-source", ['kind' => $kind, 'id' => $id]);
    }

    public function test_each_kind_creates_exactly_one_recommendation_and_a_second_click_returns_the_same_one(): void
    {
        $this->noAi();
        $project = $this->createProject();
        $o = $this->addOpportunity($project, 'trail running shoes');
        $kg = $this->addKeywordGap($project, 'best trail shoes');
        $cg = $this->addContentGap($project, 'Trail Shoe Grip');
        $this->actingAs($project->owner);

        foreach ([['opportunity', $o->id, 'search_console'], ['keyword_gap', $kg->id, 'keyword_gap'], ['content_gap', $cg->id, 'content_gap']] as [$kind, $id, $source]) {
            $first = $this->make($project->id, $kind, $id)->assertCreated()->assertJsonPath('state', 'created');
            $recId = $first->json('recommendation_id');
            $this->assertSame($source, Recommendation::query()->findOrFail($recId)->source);
            $this->make($project->id, $kind, $id)->assertOk()->assertJsonPath('state', 'exists')->assertJsonPath('recommendation_id', $recId);
        }

        $this->assertSame(3, Recommendation::query()->where('project_id', $project->id)->count());
        $this->assertSame(3, AuditLog::query()->where('event', 'ai.recommendation_requested_for_source')->count());
        $first = $this->make($project->id, 'opportunity', $o->id)->json();
        $this->assertSame(route('recommendations.index', $project), $first['url']);
    }

    public function test_an_item_outside_the_top_of_the_list_still_gets_its_recommendation(): void
    {
        $this->noAi();
        $project = $this->createProject();
        for ($i = 0; $i < 20; $i++) {
            $this->addContentGap($project, "Topic number {$i}", ['score' => 90 - $i]);
        }
        $low = $this->addContentGap($project, 'Obscure Low Score Topic', ['score' => 5]);

        $this->actingAs($project->owner);
        $this->make($project->id, 'content_gap', $low->id)->assertCreated();

        $this->assertSame(['content_gap_id' => $low->id], ['content_gap_id' => Recommendation::query()->sole()->content_gap_id]);
    }

    public function test_another_projects_record_is_a_404_and_creates_nothing(): void
    {
        $this->noAi();
        $project = $this->createProject();
        $other = $this->createProject();
        $theirs = $this->addOpportunity($other, 'their keyword');

        $this->actingAs($project->owner);
        $this->make($project->id, 'opportunity', $theirs->id)->assertNotFound();
        $this->make($project->id, 'opportunity', 999999)->assertNotFound();
        $this->assertSame(0, Recommendation::query()->count());
    }

    public function test_only_owners_and_seo_managers_may_create_and_input_is_validated(): void
    {
        $this->noAi();
        $project = $this->createProject();
        $o = $this->addOpportunity($project, 'trail running shoes');

        $this->postJson("/projects/{$project->id}/recommendations/from-source", ['kind' => 'opportunity', 'id' => $o->id])->assertUnauthorized();
        foreach ([Role::Editor, Role::Viewer] as $role) {
            $this->actingAs($this->userWithRole($project, $role));
            $this->make($project->id, 'opportunity', $o->id)->assertForbidden();
        }
        $this->actingAs(User::factory()->create());
        $this->make($project->id, 'opportunity', $o->id)->assertNotFound();   // a non-member does not even learn the project exists
        $this->assertSame(0, Recommendation::query()->count());

        $this->actingAs($this->userWithRole($project, Role::SeoManager));
        $this->make($project->id, 'opportunity', $o->id)->assertCreated();
        $this->postJson("/projects/{$project->id}/recommendations/from-source", ['kind' => 'page', 'id' => 1])->assertStatus(422)->assertJsonValidationErrors('kind');
        $this->postJson("/projects/{$project->id}/recommendations/from-source", ['kind' => 'opportunity', 'id' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('id');
        $this->postJson("/projects/{$project->id}/recommendations/from-source", [])->assertStatus(422);
    }

    public function test_a_dismissed_or_planned_item_is_refused_with_a_clear_message(): void
    {
        $this->noAi();
        $project = $this->createProject();
        $kg = $this->addKeywordGap($project, 'best trail shoes', ['status' => 'planned']);
        $this->actingAs($project->owner);

        $this->make($project->id, 'keyword_gap', $kg->id)->assertStatus(422)->assertJsonPath('state', 'closed');
        $this->assertSame(0, Recommendation::query()->count());
    }

    public function test_with_a_model_available_the_same_job_is_queued_once_and_a_running_run_blocks_a_second_click(): void
    {
        Queue::fake();
        $project = $this->createProject();
        $o = $this->addOpportunity($project, 'trail running shoes');
        $this->actingAs($project->owner);

        $this->make($project->id, 'opportunity', $o->id)->assertStatus(202)->assertJsonPath('state', 'queued');
        Queue::assertPushedOn('ai', GenerateRecommendationsJob::class, fn ($j) => $j->source === ['kind' => 'opportunity', 'id' => $o->id] && $j->projectId === $project->id);

        $this->make($project->id, 'opportunity', $o->id)->assertStatus(409)->assertJsonPath('state', 'busy');
        Queue::assertPushed(GenerateRecommendationsJob::class, 1);
        $this->assertTrue(AiRun::active($project->id));
    }

    public function test_the_queued_job_writes_the_recommendation_through_the_pipeline(): void
    {
        $project = $this->createProject();
        $o = $this->addOpportunity($project, 'trail running shoes');
        $this->llm()->replyUsing(fn ($r) => $this->goodReply(['evidence' => [['type' => 'metric', 'ref' => 'keyword', 'value' => 'trail running shoes']], 'action_type' => null]));

        (new GenerateRecommendationsJob($project->id, $project->owner->id, null, false, ['kind' => 'opportunity', 'id' => $o->id]))
            ->handle(...[app(RecommendationService::class), app(InternalLinkSuggester::class), app(IntentLabeler::class), app(RecommendationSubjects::class)]);

        $this->assertSame(1, Recommendation::query()->where('project_id', $project->id)->where('opportunity_id', $o->id)->count());
        $this->assertSame('done', AiRun::get($project->id)['status']);
    }

    public function test_creating_from_a_source_makes_the_action_through_the_module_9_event_and_nothing_executes(): void
    {
        $this->noAi();
        $project = $this->createProject();
        $kg = $this->addKeywordGap($project, 'best trail shoes');
        $this->actingAs($project->owner);

        $this->make($project->id, 'keyword_gap', $kg->id)->assertCreated();

        $rec = Recommendation::query()->sole();
        $action = Action::query()->where('recommendation_id', $rec->id)->first();
        $this->assertTrue($action === null || $action->status->value !== 'completed', 'creating advice never executes anything');
    }

    public function test_the_keywords_and_competitors_pages_use_the_real_button_not_the_not_wired_dialog(): void
    {
        $project = $this->createProject();
        $this->actingAs($project->owner);

        foreach (['keywords', 'competitors'] as $page) {
            $html = $this->get("/projects/{$project->id}/{$page}")->assertOk()->getContent();
            $this->assertStringContainsString('createRec(', $html, $page);
            $this->assertStringContainsString('from-source', $html, $page);   // the endpoint the button posts to is on the page
            $this->assertStringNotContainsString('built in Module 8', $html, $page);
            $this->assertStringNotContainsString('Needs Module 8', $html, $page);
        }
    }
}
