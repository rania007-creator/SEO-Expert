<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Contracts\LlmClient;
use App\Enums\Role;
use App\Jobs\Ai\GenerateRecommendationsJob;
use App\Models\AiRequest;
use App\Models\AuditLog;
use App\Models\ContentSuggestion;
use App\Models\InternalLinkSuggestion;
use App\Models\Keyword;
use App\Models\KeywordIntentLabel;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use App\Services\Ai\RecommendationService;
use App\Services\Ai\UnconfiguredLlmClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** Module 8 over HTTP: page, JSON, background generation, decisions, briefs, export, roles, isolation, limits. */
class RecommendationsHttpTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    /** Every Module 8 project route besides the page itself (the authorization matrix test requires each one to be covered). */
    public const ROUTE_NAMES = ['recommendations.data', 'recommendations.export', 'recommendations.generate', 'recommendations.content', 'recommendations.content.update',
        'recommendations.links.update', 'recommendations.intents.update', 'recommendations.regenerate', 'recommendations.update', 'recommendations.from-source', 'recommendations.advice'];

    private function url(Project $p, string $path = ''): string
    {
        return "/projects/{$p->id}/recommendations{$path}";
    }

    /** @return array{0: Project, 1: Recommendation} */
    private function seeded(): array
    {
        [$project] = $this->projectWithIssues();
        $this->llm()->replyUsing(fn ($q) => $this->adaptiveReply($q));
        app(RecommendationService::class)->run($project);

        return [$project, Recommendation::query()->where('project_id', $project->id)->firstOrFail()];
    }

    private function as(Project $p, Role $role): User
    {
        return $role === Role::Owner ? $p->owner : $this->userWithRole($p, $role);
    }

    public function test_page_shows_real_data_to_every_member_without_any_sample_notice(): void
    {
        [$project, $rec] = $this->seeded();

        foreach ([Role::Owner, Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            $this->actingAs($this->as($project, $role))->get($this->url($project))->assertOk()
                ->assertSee('aiModule', false)->assertSee('Missing meta description on 2 pages', false)
                ->assertDontSee('Static preview')->assertDontSee('sample data');
        }
    }

    public function test_data_endpoint_returns_the_documented_shape_and_role_flags(): void
    {
        [$project, $rec] = $this->seeded();

        $json = $this->actingAs($project->owner)->getJson($this->url($project, '/data'))->assertOk()->json();

        foreach (['meta', 'project', 'categories', 'sources', 'priorities', 'levels', 'statuses', 'intent_labels', 'recommendations', 'links', 'intents', 'assistant', 'history', 'usage'] as $k) {
            $this->assertArrayHasKey($k, $json);
        }
        $r = $json['recommendations'][0];
        foreach (['id', 'title', 'category', 'priority', 'impact', 'effort', 'confidence', 'status', 'source', 'url', 'problem', 'why', 'steps', 'evidence', 'ai', 'created'] as $k) {
            $this->assertArrayHasKey($k, $r);
        }
        $this->assertTrue($json['meta']['can_manage']);
        $this->assertTrue($json['meta']['ai_enabled']);
        $this->assertSame(['can_manage' => false, 'can_edit' => false], array_intersect_key($this->actingAs($this->as($project, Role::Viewer))->getJson($this->url($project, '/data'))->json('meta'), ['can_manage' => 1, 'can_edit' => 1]));
        $this->assertSame(['can_manage' => false, 'can_edit' => true], array_intersect_key($this->actingAs($this->as($project, Role::Editor))->getJson($this->url($project, '/data'))->json('meta'), ['can_manage' => 1, 'can_edit' => 1]));
    }

    public function test_generate_queues_a_job_on_the_ai_queue_and_blocks_a_second_run(): void
    {
        [$project] = $this->projectWithIssues();
        Queue::fake();

        $this->actingAs($project->owner)->postJson($this->url($project, '/generate'))->assertStatus(202)->assertJsonPath('meta.running', true);
        Queue::assertPushedOn('ai', GenerateRecommendationsJob::class);
        $this->actingAs($project->owner)->postJson($this->url($project, '/generate'))->assertStatus(409);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.recommendations_requested')->exists());
    }

    public function test_generate_end_to_end_with_the_sync_queue_fills_the_page_data(): void
    {
        [$project] = $this->projectWithIssues();
        $this->llm()->replyUsing(fn ($q) => $this->adaptiveReply($q));

        $json = $this->actingAs($project->owner)->postJson($this->url($project, '/generate'))->assertStatus(202)->json();

        $this->assertCount(1, $json['recommendations']);
        $this->assertTrue($json['recommendations'][0]['ai']);
        $this->assertSame('done', $json['meta']['run']['status']);
        $this->assertFalse($json['meta']['running']);
        $this->assertSame(1, $json['meta']['used']);
    }

    public function test_only_owner_and_seo_manager_may_generate_decide_and_regenerate(): void
    {
        [$project, $rec] = $this->seeded();
        Queue::fake();
        $link = InternalLinkSuggestion::create(['project_id' => $project->id, 'source_url' => 'https://a', 'source_hash' => sha1('a'), 'target_url' => 'https://b', 'target_hash' => sha1('b'), 'anchor' => 'x', 'reason' => 'r', 'relevance' => 50]);
        $k = Keyword::create(['project_id' => $project->id, 'keyword' => 'kw', 'normalized' => 'kw', 'source' => 'manual']);
        $label = KeywordIntentLabel::create(['project_id' => $project->id, 'keyword_id' => $k->id]);

        foreach ([Role::Editor, Role::Viewer] as $role) {
            $u = $this->as($project, $role);
            $this->actingAs($u)->postJson($this->url($project, '/generate'))->assertForbidden();
            $this->actingAs($u)->patchJson($this->url($project, "/{$rec->id}"), ['status' => 'done'])->assertForbidden();
            $this->actingAs($u)->postJson($this->url($project, "/{$rec->id}/regenerate"))->assertForbidden();
            $this->actingAs($u)->patchJson($this->url($project, "/links/{$link->id}"), ['status' => 'accepted'])->assertForbidden();
            $this->actingAs($u)->patchJson($this->url($project, "/intents/{$label->id}"), ['intent' => 'local'])->assertForbidden();
        }
        $this->assertSame('new', $rec->fresh()->status);

        $m = $this->as($project, Role::SeoManager);
        $this->actingAs($m)->patchJson($this->url($project, "/{$rec->id}"), ['status' => 'accepted'])->assertOk()->assertJsonPath('recommendations.0.status', 'accepted');
        $this->actingAs($m)->patchJson($this->url($project, "/links/{$link->id}"), ['status' => 'accepted'])->assertOk();
        $this->actingAs($m)->patchJson($this->url($project, "/intents/{$label->id}"), ['intent' => 'local'])->assertOk();
        $this->actingAs($m)->postJson($this->url($project, "/{$rec->id}/regenerate"))->assertStatus(202);
        $this->assertSame('accepted', $link->fresh()->status);
        $this->assertSame('local', $k->fresh()->intent);
        $this->assertTrue(AuditLog::query()->where('event', 'recommendation.status_changed')->exists());
    }

    public function test_status_validation_and_unknown_values_are_rejected(): void
    {
        [$project, $rec] = $this->seeded();

        $this->actingAs($project->owner)->patchJson($this->url($project, "/{$rec->id}"), ['status' => 'bogus'])->assertStatus(422);
        $this->actingAs($project->owner)->patchJson($this->url($project, "/{$rec->id}"), [])->assertStatus(422);
        $this->actingAs($project->owner)->patchJson($this->url($project, '/intents/'.KeywordIntentLabel::create(['project_id' => $project->id, 'keyword_id' => Keyword::create(['project_id' => $project->id, 'keyword' => 'z', 'normalized' => 'z', 'source' => 'manual'])->id])->id), ['intent' => 'shopping'])->assertStatus(422);
    }

    public function test_rows_of_another_project_are_a_404_and_other_projects_data_never_listed(): void
    {
        [$mine, $rec] = $this->seeded();
        $other = $this->createProject(attributes: ['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        $this->addIssue($this->completedCrawl($other), 'H1_MISSING', null, 'high');
        app(RecommendationService::class)->run($other);
        $theirs = Recommendation::query()->where('project_id', $other->id)->firstOrFail();

        $this->actingAs($mine->owner)->patchJson($this->url($mine, "/{$theirs->id}"), ['status' => 'done'])->assertNotFound();
        $this->actingAs($mine->owner)->postJson($this->url($mine, "/{$theirs->id}/regenerate"))->assertNotFound();
        $titles = array_column($this->actingAs($mine->owner)->getJson($this->url($mine, '/data'))->json('recommendations'), 'title');
        $this->assertNotContains('Missing H1 heading', $titles);
        $this->assertSame('new', $theirs->fresh()->status);
        $this->actingAs($other->owner)->getJson($this->url($mine, '/data'))->assertNotFound();
    }

    public function test_content_brief_validation_roles_save_and_history(): void
    {
        [$project] = $this->projectWithIssues();
        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);
        $editor = $this->as($project, Role::Editor);
        $form = ['keyword' => 'trail shoe grip', 'url' => '/guides/x', 'type' => 'guide', 'tone' => 'clear', 'length' => 'short'];

        $this->actingAs($this->as($project, Role::Viewer))->postJson($this->url($project, '/content'), $form)->assertForbidden();
        $this->actingAs($editor)->postJson($this->url($project, '/content'), ['keyword' => 'ab'] + $form)->assertStatus(422)->assertJsonValidationErrors('keyword');
        $this->actingAs($editor)->postJson($this->url($project, '/content'), ['url' => 'javascript:alert(1)'] + $form)->assertStatus(422)->assertJsonValidationErrors('url');
        $this->actingAs($editor)->postJson($this->url($project, '/content'), ['type' => 'poem'] + $form)->assertStatus(422);
        $this->actingAs($editor)->postJson($this->url($project, '/content'), ['keyword' => str_repeat('a', 81)] + $form)->assertStatus(422);

        $json = $this->actingAs($editor)->postJson($this->url($project, '/content'), $form)->assertCreated()->json();
        $this->assertSame('template', $json['brief']['source']);
        $this->assertSame('trail shoe grip', $json['brief']['keyword']);
        $this->assertCount(1, $json['history']);
        $this->assertDatabaseHas('content_suggestions', ['project_id' => $project->id, 'user_id' => $editor->id, 'status' => 'draft']);

        $id = $json['brief']['id'];
        $this->actingAs($this->as($project, Role::Viewer))->patchJson($this->url($project, "/content/{$id}"), ['status' => 'accepted'])->assertForbidden();
        $this->actingAs($editor)->patchJson($this->url($project, "/content/{$id}"), ['status' => 'accepted'])->assertOk()->assertJsonPath('history.0.status', 'accepted');
        $this->assertSame('accepted', ContentSuggestion::query()->find($id)->status);
        $this->actingAs($editor)->patchJson($this->url($project, "/content/{$id}"), ['status' => 'bogus'])->assertStatus(422);
    }

    public function test_content_briefs_of_another_project_are_a_404(): void
    {
        [$project] = $this->projectWithIssues();
        $other = $this->createProject(attributes: ['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        $row = ContentSuggestion::create(['project_id' => $other->id, 'type' => 'guide', 'keyword' => 'x', 'tone' => 'clear', 'length' => 'short', 'source' => 'template', 'body' => [], 'status' => 'draft']);

        $this->actingAs($project->owner)->patchJson($this->url($project, "/content/{$row->id}"), ['status' => 'accepted'])->assertNotFound();
    }

    public function test_generation_routes_are_throttled_per_user_and_project(): void
    {
        [$project] = $this->projectWithIssues();
        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);
        $form = ['keyword' => 'trail shoe grip', 'type' => 'guide', 'tone' => 'clear', 'length' => 'short'];

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($project->owner)->postJson($this->url($project, '/content'), $form)->assertCreated();
        }
        $this->actingAs($project->owner)->postJson($this->url($project, '/content'), $form)->assertStatus(429);
    }

    public function test_export_respects_filters_and_neutralises_spreadsheet_formulas(): void
    {
        [$project, $rec] = $this->seeded();
        Recommendation::query()->whereKey($rec->id)->update(['title' => '=HYPERLINK("http://evil.test","x")']);
        Recommendation::create(['project_id' => $project->id, 'subject_hash' => sha1('b'), 'category' => 'content', 'source' => 'content_gap', 'origin' => 'rule_fallback', 'title' => 'Second one', 'problem' => 'p', 'why' => 'w',
            'steps' => ['s'], 'evidence' => ['e'], 'priority' => 'low', 'impact' => 'low', 'effort' => 'low', 'confidence' => 60, 'status' => 'dismissed']);

        $all = $this->actingAs($this->as($project, Role::Viewer))->get($this->url($project, '/export?status=all'))->assertOk();
        $this->assertStringContainsString('text/csv', $all->headers->get('Content-Type'));
        $body = $all->streamedContent();
        $this->assertStringContainsString('Second one', $body);
        $this->assertStringContainsString("'=HYPERLINK", $body);
        $default = $this->actingAs($project->owner)->get($this->url($project, '/export'))->streamedContent();
        $this->assertStringNotContainsString('Second one', $default);            // dismissed advice is not in the default (active) view
        $cat = $this->actingAs($project->owner)->get($this->url($project, '/export?status=all&category=content'))->streamedContent();
        $this->assertStringNotContainsString('HYPERLINK', $cat);
        $this->actingAs($project->owner)->get($this->url($project, '/export?priority=urgent'))->assertStatus(302);
    }

    public function test_xss_in_recommendation_text_is_not_rendered_as_html_in_the_page(): void
    {
        [$project, $rec] = $this->seeded();
        $rec->update(['title' => '<script>alert("xss")</script>', 'problem' => '</script><script>alert(1)</script>']);

        $html = $this->actingAs($project->owner)->get($this->url($project))->getContent();

        $this->assertStringNotContainsString('<script>alert("xss")</script>', $html);
        $this->assertStringNotContainsString('</script><script>alert(1)', $html);
    }

    public function test_the_api_key_is_never_in_the_page_the_json_or_the_logs(): void
    {
        [$project] = $this->projectWithIssues();
        config(['seo.ai.api_key' => 'sk-live-TOPSECRET-999', 'seo.ai.driver' => 'openai']);
        Log::spy();
        $this->llm()->replyUsing(fn ($q) => $this->adaptiveReply($q));

        $post = $this->actingAs($project->owner)->postJson($this->url($project, '/generate'))->getContent();
        $page = $this->actingAs($project->owner)->get($this->url($project))->getContent();
        $json = $this->actingAs($project->owner)->getJson($this->url($project, '/data'))->getContent();

        foreach ([$post, $page, $json] as $out) {
            $this->assertStringNotContainsString('TOPSECRET', $out);
        }
        $this->assertSame(0, AiRequest::query()->where('error', 'like', '%TOPSECRET%')->count());
        $this->assertStringNotContainsString('TOPSECRET', json_encode(AiRequest::query()->get()->toArray()));
    }

    public function test_unverified_project_and_non_members_cannot_use_it(): void
    {
        $project = $this->createProject(verified: false);
        $this->actingAs($project->owner)->get($this->url($project))->assertForbidden();
        $this->actingAs($project->owner)->postJson($this->url($project, '/generate'))->assertForbidden();

        $verified = $this->createProject(attributes: ['domain' => 'v.test', 'base_url' => 'https://v.test']);
        $this->actingAs(User::factory()->create())->postJson($this->url($verified, '/generate'))->assertNotFound();
        auth()->logout();
        $this->postJson($this->url($verified, '/generate'))->assertUnauthorized();
    }

    public function test_sidebar_link_and_entry_page_still_work(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/keywords")->assertOk()->assertSee($this->url($project), false)->assertSee('AI Assistant');
        $this->actingAs($project->owner)->get('/recommendations')->assertRedirect($this->url($project));
        $this->actingAs(User::factory()->create())->get('/recommendations')->assertOk()->assertSee('You don&#039;t have access to any projects yet.', false);
    }

    public function test_empty_project_shows_the_empty_state_data(): void
    {
        $project = $this->createProject();

        $json = $this->actingAs($project->owner)->getJson($this->url($project, '/data'))->assertOk()->json();

        $this->assertSame([], $json['recommendations']);
        $this->assertFalse($json['meta']['has_crawl']);
        $this->assertSame('idle', $json['meta']['run']['status']);
        Cache::flush();
    }
}
