<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Contracts\LlmClient;
use App\Models\AiRequest;
use App\Models\CompetitorPage;
use App\Models\ContentGap;
use App\Models\ContentSuggestion;
use App\Models\Project;
use App\Services\Ai\ContentAssistant;
use App\Services\Ai\LlmException;
use App\Services\Ai\UnconfiguredLlmClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** UC-15: content briefs built from the project's own keyword figures, content gap, competitor pages and real pages. */
class ContentAssistantTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    private function seed_(): Project
    {
        $project = $this->newProject();
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/category/trail-shoes', ['title' => 'Trail Shoes | Shop', 'is_indexable' => true, 'status_code' => 200, 'inbound_links' => 9, 'h1' => ['Trail shoes']]);
        $this->addPage($crawl, '/guides/trail-running-basics', ['title' => 'Trail Running Basics', 'is_indexable' => true, 'status_code' => 200, 'inbound_links' => 4]);
        $this->addPage($crawl, '/about', ['title' => 'About us', 'is_indexable' => true, 'status_code' => 200, 'inbound_links' => 1]);
        $competitor = $this->makeCompetitor($project, 'alpha-trail.com');
        CompetitorPage::create(['competitor_id' => $competitor->id, 'url' => 'https://alpha-trail.com/grip', 'url_hash' => sha1('g'), 'title' => 'Trail Shoe Grip Explained | AlphaTrail', 'headings' => [['level' => 2, 'text' => 'Lug depth by terrain']], 'word_count' => 1800]);
        ContentGap::create(['project_id' => $project->id, 'topic' => 'trail shoe grip', 'topic_hash' => sha1('tsg'), 'competitor_ids' => [$competitor->id], 'related_pages' => 1, 'content_type' => 'guide', 'action' => 'create_new',
            'title' => 'Trail Shoe Grip', 'slug' => 'trail-shoe-grip', 'missing' => ['lug depth', 'rubber compounds'], 'score' => 80, 'status' => 'open', 'detected_at' => now()]);

        return $project;
    }

    private function input(array $o = []): array
    {
        return $o + ['keyword' => 'Trail Shoe Grip', 'url' => null, 'type' => 'guide', 'tone' => 'clear', 'length' => 'medium'];
    }

    private function aiBrief(array $o = []): array
    {
        return $o + [
            'title' => 'Trail Shoe Grip: Lugs and Rubber', 'meta' => 'How trail shoe grip works, which lug depth suits which terrain, and how rubber compounds change traction on wet rock and mud.',
            'h1' => 'Trail shoe grip', 'outline' => [['h2' => 'Lug depth', 'points' => ['Match depth to terrain']], ['h2' => 'Rubber compounds', 'points' => ['Soft versus hard']], ['h2' => 'Wet rock', 'points' => ['Test on wet rock']]],
            'faqs' => ['What is lug depth?', 'Does softer rubber wear faster?', 'Which grip suits mud?'], 'links' => [['url' => 'https://example-shop.com/category/trail-shoes', 'title' => 'ignored']],
        ];
    }

    public function test_ai_brief_is_built_from_project_facts_and_links_only_to_real_pages(): void
    {
        $project = $this->seed_();
        $this->llm()->reply($this->aiBrief());

        $b = app(ContentAssistant::class)->generate($project, $project->owner_id, $this->input());

        $this->assertSame('ai', $b['source']);
        $this->assertSame('Trail Shoe Grip: Lugs and Rubber', $b['title']);
        $this->assertSame([['url' => 'https://example-shop.com/category/trail-shoes', 'title' => 'Trail Shoes | Shop']], $b['links']);
        $this->assertContains('Content gap: trail shoe grip', $b['based_on']);
        $prompt = $this->llm()->requests[0]->user;
        foreach (['keyword: trail shoe grip', 'missing_subtopics[1]: lug depth', 'missing_subtopics[2]: rubber compounds', 'competitor_page_titles[1]: Trail Shoe Grip Explained | AlphaTrail', 'https://example-shop.com/category/trail-shoes | Trail Shoes | Shop', 'target_words: 1500'] as $needle) {
            $this->assertStringContainsString($needle, $prompt);
        }
        $this->assertStringNotContainsString('/about | About us', explode('link_candidates[1]', $prompt)[0]);
        $this->assertSame(1, ContentSuggestion::query()->where('project_id', $project->id)->where('status', 'draft')->count());
        $this->assertSame(1, AiRequest::query()->where('purpose', 'content_brief')->count());
        $this->assertContains(true, array_column(array_filter($b['checks'], fn ($c) => str_contains($c['text'], 'missing subtopics')), 'ok'));
    }

    public function test_invalid_ai_answers_fall_back_to_a_template_that_still_uses_the_real_gap_and_pages(): void
    {
        $project = $this->seed_();
        $this->llm()->replyUsing(fn () => $this->aiBrief(['title' => str_repeat('Way too long title ', 6), 'links' => [['url' => 'https://evil.test/x', 'title' => 'x']]]));

        $b = app(ContentAssistant::class)->generate($project, $project->owner_id, $this->input(['tone' => 'friendly']));

        $this->assertSame('template', $b['source']);
        $this->assertStringContainsString('did not pass the checks', $b['notice']);
        $this->assertCount(3, $this->llm()->requests);
        $this->assertSame('Trail Shoe Grip: The Complete Guide', $b['title']);
        $h2s = array_column($b['outline'], 'h2');
        $this->assertContains('Lug Depth', $h2s);                  // missing subtopics of the content gap become sections
        $this->assertContains('Rubber Compounds', $h2s);
        $this->assertSame('https://example-shop.com/category/trail-shoes', $b['links'][0]['url']);
        $this->assertContains('https://example-shop.com/guides/trail-running-basics', array_column($b['links'], 'url'));
    }

    public function test_without_a_provider_the_template_works_and_is_labelled(): void
    {
        $project = $this->seed_();
        $this->app->instance(LlmClient::class, new UnconfiguredLlmClient);
        $this->app->forgetInstance(ContentAssistant::class);

        $b = app(ContentAssistant::class)->generate($project, null, $this->input(['keyword' => 'marathon pacing', 'type' => 'comparison', 'length' => 'long']));

        $this->assertSame('template', $b['source']);
        $this->assertStringContainsString('No AI provider is configured', $b['notice']);
        $this->assertSame(2500, $b['words']);
        $this->assertContains('Side-by-side comparison', array_column($b['outline'], 'h2'));
        $this->assertLessThanOrEqual(60, mb_strlen($b['title']));
        $this->assertSame(0, AiRequest::query()->count());
    }

    public function test_provider_failure_and_budget_use_the_template_with_a_plain_notice(): void
    {
        $project = $this->seed_();
        $this->llm()->failAlways(LlmException::TIMEOUT);
        $b = app(ContentAssistant::class)->generate($project, null, $this->input());
        $this->assertSame('template', $b['source']);
        $this->assertStringContainsString('did not answer', $b['notice']);

        config(['seo.ai.daily_request_limit' => 1]);
        $this->llm()->failAlways(LlmException::TIMEOUT);
        $again = app(ContentAssistant::class)->generate($project, null, $this->input());
        $this->assertStringContainsString('daily AI request limit', $again['notice']);
    }

    public function test_existing_page_facts_and_search_figures_are_included(): void
    {
        $project = $this->seed_();
        $this->seedQuery($project, 'trail shoe grip', 'https://example-shop.com/guides/trail-running-basics', 1, 36, 8.0);
        $this->runPipeline($project);
        $this->llm()->reply($this->aiBrief());

        app(ContentAssistant::class)->generate($project, null, $this->input(['url' => '/guides/trail-running-basics']));

        $prompt = $this->llm()->requests[0]->user;
        $this->assertStringContainsString('target_page.url: https://example-shop.com/guides/trail-running-basics', $prompt);
        $this->assertStringContainsString('target_page.title: Trail Running Basics', $prompt);
        $this->assertStringContainsString('our_search_figures_28_days.position: 8', $prompt);
        $this->assertStringContainsString('our_search_figures_28_days', $prompt);
    }

    public function test_other_projects_pages_never_appear_as_link_candidates(): void
    {
        $project = $this->seed_();
        $other = $this->createProject(attributes: ['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        $this->addPage($this->completedCrawl($other), '/trail-shoes-grip', ['title' => 'Trail shoe grip OTHER', 'is_indexable' => true, 'status_code' => 200, 'inbound_links' => 50]);
        $this->llm()->reply($this->aiBrief());

        $b = app(ContentAssistant::class)->generate($project, null, $this->input());

        $this->assertStringNotContainsString('other-site.test', $this->llm()->requests[0]->user);
        $this->assertStringNotContainsString('other-site.test', json_encode($b));
    }
}
