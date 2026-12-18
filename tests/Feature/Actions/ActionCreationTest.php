<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Enums\ActionStatus as S;
use App\Enums\Role;
use App\Events\RecommendationCreated;
use App\Models\Action;
use App\Models\InternalLinkSuggestion;
use App\Models\Issue;
use App\Models\Page;
use App\Models\Project;
use App\Models\Recommendation;
use App\Services\Actions\ActionFactory;
use App\Services\Ai\RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** Module 8 → Module 9: recommendations become actions, idempotently, with the configured risk. */
class ActionCreationTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    private int $n = 0;

    private function rec(array $over = []): Recommendation
    {
        $this->n++;
        [$project, $crawl] = $this->projectWithIssues($this->n === 1 ? 'example-shop.com' : "shop{$this->n}.example.org");
        $issue = Issue::query()->where('project_id', $project->id)->first();

        return Recommendation::create($over + ['project_id' => $project->id, 'subject_hash' => sha1(uniqid('', true)), 'category' => 'onpage', 'source' => 'onpage', 'origin' => 'rule_fallback',
            'title' => 'Write a meta description', 'url' => 'https://example-shop.com/products/a', 'problem' => 'No description.', 'why' => 'Better snippet.', 'steps' => ['Write one.'], 'evidence' => ['Audit rule META_MISSING'],
            'priority' => 'high', 'impact' => 'medium', 'effort' => 'low', 'issue_id' => $issue->id, 'page_id' => $issue->page_id, 'status' => 'new']);
    }

    public function test_the_recommendation_pipeline_announces_every_recommendation(): void
    {
        Event::fake([RecommendationCreated::class]);
        [$project] = $this->projectWithIssues();
        $this->llm()->replyUsing(fn ($q) => $this->adaptiveReply($q));
        $out = app(RecommendationService::class)->run($project);

        Event::assertDispatchedTimes(RecommendationCreated::class, $out['created']);
        $this->assertGreaterThan(0, $out['created']);
    }

    public function test_running_the_pipeline_creates_actions_in_the_database(): void
    {
        [$project] = $this->projectWithIssues();
        $this->llm()->replyUsing(fn ($q) => $this->adaptiveReply($q));
        app(RecommendationService::class)->run($project);

        $a = Action::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertNotNull($a->recommendation_id);
        $this->assertSame('meta_description_update', $a->type->value);   // derived from the META_MISSING rule
        $this->assertSame('low', $a->risk_level);
        $this->assertSame(S::Recommended, $a->status);                    // no value yet: a person writes it first
    }

    public function test_an_ai_value_goes_straight_to_the_approval_queue_and_risk_comes_from_config(): void
    {
        $rec = $this->rec(['origin' => 'ai', 'action_type' => 'redirect_create', 'suggested_value' => '/offers', 'risk' => 'low', 'automation_level' => 'auto_executable']);   // the model claims low
        $a = app(ActionFactory::class)->fromRecommendation($rec);

        $this->assertSame(['redirect_create', 'high', S::PendingApproval, true], [$a->type->value, $a->risk_level, $a->status, $a->is_ai]);
        $this->assertSame(['detected', 'recommended', 'pending_approval'], $a->history()->pluck('to_status')->all());
        $this->assertSame('high', $a->priority);
        $this->assertSame(['Audit rule META_MISSING'], $a->evidence);
        $this->assertNotNull($a->detected_at);
    }

    public function test_current_value_is_read_from_the_crawl_when_the_action_is_created(): void
    {
        $rec = $this->rec(['action_type' => 'meta_title_update', 'suggested_value' => 'Better title']);
        Page::query()->whereKey($rec->page_id)->update(['title' => 'Product A']);
        $a = app(ActionFactory::class)->fromRecommendation($rec);

        $this->assertSame(['Product A', 'Better title', S::PendingApproval], [$a->current_value, $a->proposed_value, $a->status]);
    }

    public function test_creating_twice_gives_the_same_action(): void
    {
        $rec = $this->rec();
        $f = app(ActionFactory::class);
        $one = $f->fromRecommendation($rec);
        $two = $f->fromRecommendation($rec->fresh());

        $this->assertSame($one->id, $two->id);
        $this->assertSame(1, Action::query()->count());
    }

    public function test_dismissed_recommendations_and_unknown_rules_are_handled(): void
    {
        $f = app(ActionFactory::class);
        $this->assertNull($f->fromRecommendation($this->rec(['status' => 'dismissed'])));

        $manual = $this->rec(['issue_id' => null, 'page_id' => null, 'url' => null]);
        $a = $f->fromRecommendation($manual);
        $this->assertSame(['manual_task', S::Recommended], [$a->type->value, $a->status]);
        $this->assertTrue($a->isManual());
    }

    public function test_sync_creates_the_missing_actions_for_existing_recommendations(): void
    {
        $rec = $this->rec();
        $this->rec();   // a second project's recommendation must not be touched
        $owner = $rec->project_id ? Project::find($rec->project_id)->owner : null;

        $this->actingAs($owner)->postJson("/projects/{$rec->project_id}/actions/sync")->assertOk()->assertJsonPath('created', 1);
        $this->actingAs($owner)->postJson("/projects/{$rec->project_id}/actions/sync")->assertOk()->assertJsonPath('created', 0);
        $this->assertSame(1, Action::query()->where('project_id', $rec->project_id)->count());
        $this->assertSame(1, Action::query()->count());
    }

    public function test_send_to_action_center_from_a_recommendation(): void
    {
        $rec = $this->rec();
        $project = Project::find($rec->project_id);
        $editor = $this->userWithRole($project, Role::Editor);

        $this->actingAs($editor)->postJson("/projects/{$project->id}/actions/from-recommendation/{$rec->id}")->assertForbidden();
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/from-recommendation/{$rec->id}")->assertOk()->assertJsonPath('created', true);
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/from-recommendation/{$rec->id}")->assertOk()->assertJsonPath('created', false);
        $rec->update(['status' => 'dismissed']);
        $other = $this->rec();
        $other->update(['status' => 'dismissed']);
        $this->actingAs(Project::find($other->project_id)->owner)->postJson("/projects/{$other->project_id}/actions/from-recommendation/{$other->id}")->assertStatus(422);
        // another project's recommendation id is a 404
        $this->actingAs($project->owner)->postJson("/projects/{$project->id}/actions/from-recommendation/{$other->id}")->assertNotFound();
    }

    public function test_an_accepted_link_idea_becomes_an_internal_link_action(): void
    {
        [$project] = $this->projectWithIssues();
        $link = InternalLinkSuggestion::create(['project_id' => $project->id, 'source_url' => 'https://example-shop.com/blog/guide', 'source_hash' => sha1('s'), 'target_url' => 'https://example-shop.com/products/a',
            'target_hash' => sha1('t'), 'target_title' => 'Product A', 'anchor' => 'trail shoes', 'needs_insertion' => true, 'reason' => 'Same topic.', 'relevance' => 88, 'status' => 'suggested']);

        $this->actingAs($project->owner)->patchJson("/projects/{$project->id}/recommendations/links/{$link->id}", ['status' => 'accepted'])->assertOk();
        $this->actingAs($project->owner)->patchJson("/projects/{$project->id}/recommendations/links/{$link->id}", ['status' => 'accepted'])->assertOk();

        $a = Action::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame(['internal_link_add', S::PendingApproval, 'https://example-shop.com/blog/guide'], [$a->type->value, $a->status, $a->target_ref]);
        $this->assertStringContainsString('href="https://example-shop.com/products/a"', (string) $a->proposed_value);
        $this->assertSame(1, Action::query()->count());
    }
}
