<?php

declare(strict_types=1);

namespace Tests\Feature\Competitors;

use App\Models\Competitor;
use App\Models\CompetitorKeyword;
use App\Models\ContentGap;
use App\Models\GapCluster;
use App\Models\Keyword;
use App\Models\KeywordGap;
use App\Models\Opportunity;
use App\Models\Project;
use App\Services\Competitors\CompetitorRefreshService;
use App\Services\Competitors\GapAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCompetitorData;
use Tests\TestCase;

/** M7.5 / M7.6: keyword gaps, content gaps, opportunity actions, clusters, Module 6 integration. */
class GapAnalysisTest extends TestCase
{
    use BuildsCompetitorData, RefreshDatabase;

    /** Project with our crawl, two crawled competitors and their gaps. */
    private function analysed(): Project
    {
        $project = $this->newProject();
        $this->ourCrawl($project);
        [$a, $b] = $this->serveCompetitorSites($this->fake());
        $this->makeCompetitor($project, $a);
        $this->makeCompetitor($project, $b);
        app(CompetitorRefreshService::class)->run($project);

        return $project;
    }

    public function test_content_gaps_cover_shared_topics_and_weak_pages_only(): void
    {
        $project = $this->analysed();
        $gaps = ContentGap::where('project_id', $project->id)->get()->keyBy('action');

        // Trail shoe grip: two competitors, nothing like it on our site.
        $grip = ContentGap::where('project_id', $project->id)->where('action', 'create_new')->first();
        $this->assertNotNull($grip, 'a create-new gap exists');
        $this->assertStringContainsString('Grip', $grip->topic);
        $this->assertCount(2, $grip->competitor_ids);
        $this->assertSame(2, $grip->related_pages);
        $this->assertNull($grip->our_page);
        $this->assertLessThan(0.35, $grip->similarity);
        $this->assertContains('Lug depth by terrain', $grip->missing);
        $this->assertNotContains('Related posts', $grip->missing);          // boilerplate headings are not subtopics
        $this->assertStringStartsWith('/', $grip->slug);
        $this->assertSame('open', $grip->status);
        $this->assertContains($grip->content_type, ContentGap::TYPES);

        // Marathon plan: our page exists but is much shorter than theirs, so it is "improve", not "create".
        $marathon = ContentGap::where('project_id', $project->id)->whereIn('action', ['improve_existing', 'expand_subtopics'])->first();
        $this->assertNotNull($marathon);
        $this->assertStringContainsString('/blog/marathon-training-plan', (string) $marathon->our_page);
        $this->assertGreaterThanOrEqual(0.35, $marathon->similarity);

        // A topic only one competitor writes about, on one page, is not a gap.
        $this->assertSame(0, ContentGap::where('project_id', $project->id)->where('topic', 'like', '%Pasta%')->count());
        $this->assertSame(2, ContentGap::where('project_id', $project->id)->count());
        unset($gaps);
    }

    public function test_declining_page_from_module_6_becomes_a_refresh(): void
    {
        $project = $this->newProject();
        $this->ourCrawl($project);
        Opportunity::create(['project_id' => $project->id, 'type' => 'declining', 'subject_hash' => sha1('x'), 'query' => 'marathon training plan', 'url' => 'https://example-shop.com/blog/marathon-training-plan', 'evidence' => 'Clicks fell.', 'status' => 'open']);
        [$a, $b] = $this->serveCompetitorSites($this->fake());
        $this->makeCompetitor($project, $a);
        $this->makeCompetitor($project, $b);
        app(CompetitorRefreshService::class)->run($project);

        $this->assertSame('refresh', ContentGap::where('project_id', $project->id)->where('our_page', 'like', '%marathon%')->value('action'));
    }

    public function test_without_a_crawl_of_our_site_every_shared_topic_is_new(): void
    {
        $project = $this->newProject();
        [$a, $b] = $this->serveCompetitorSites($this->fake());
        $this->makeCompetitor($project, $a);
        $this->makeCompetitor($project, $b);
        app(CompetitorRefreshService::class)->run($project);

        $this->assertSame(['create_new'], ContentGap::where('project_id', $project->id)->pluck('action')->unique()->values()->all());
    }

    public function test_demand_from_our_search_impressions_raises_the_score(): void
    {
        $project = $this->analysed();
        $before = ContentGap::where('project_id', $project->id)->where('action', 'create_new')->value('score');

        Keyword::create(['project_id' => $project->id, 'keyword' => 'trail shoe grip', 'normalized' => 'trail shoe grip', 'current_impressions' => 20000, 'current_position' => 40.0]);
        app(GapAnalysisService::class)->run($project);

        $this->assertGreaterThan($before, ContentGap::where('project_id', $project->id)->where('action', 'create_new')->value('score'));
    }

    public function test_status_survives_a_new_analysis_and_vanished_gaps_are_removed(): void
    {
        $project = $this->analysed();
        $gap = ContentGap::where('project_id', $project->id)->where('action', 'create_new')->firstOrFail();
        $gap->update(['status' => 'planned']);

        app(GapAnalysisService::class)->run($project);
        $this->assertSame('planned', $gap->refresh()->status);

        Competitor::where('project_id', $project->id)->update(['status' => 'disabled']);
        app(GapAnalysisService::class)->run($project);
        $this->assertSame(0, ContentGap::where('project_id', $project->id)->count());
    }

    public function test_keyword_gaps_use_provider_data_and_module_6_rankings(): void
    {
        $project = $this->newProject();
        $a = $this->makeCompetitor($project, 'alpha-trail.com', ['keywords_fetched_at' => now()]);
        $b = $this->makeCompetitor($project, 'beta-run.com', ['keywords_fetched_at' => now()]);
        $rows = fn ($c, array $data) => collect($data)->each(fn ($d) => CompetitorKeyword::create(['competitor_id' => $c->id, 'keyword' => $d[0], 'normalized' => $d[0], 'position' => $d[1], 'volume' => $d[2]]));
        $rows($a, [['trail shoe grip', 3, 2900], ['hydration vest', 5, 8100], ['we rank here', 4, 1000], ['far away', 45, 500], ['weak for us', 6, 700]]);
        $rows($b, [['trail shoe grip', 8, 2900], ['we rank here', 9, 1000]]);
        // Module 6: we rank well for one keyword, and badly (position 70) for another.
        Keyword::create(['project_id' => $project->id, 'keyword' => 'we rank here', 'normalized' => 'we rank here', 'current_impressions' => 400, 'current_position' => 7.0]);
        Keyword::create(['project_id' => $project->id, 'keyword' => 'weak for us', 'normalized' => 'weak for us', 'current_impressions' => 30, 'current_position' => 70.0]);

        $fake = $this->connectProvider($project);
        $fake->metrics = ['trail shoe grip' => ['volume' => 2900, 'difficulty' => 40], 'hydration vest' => ['volume' => 8100, 'difficulty' => 60]];
        app(GapAnalysisService::class)->run($project);

        $gaps = KeywordGap::where('project_id', $project->id)->get()->keyBy('normalized');
        $this->assertEqualsCanonicalizing(['trail shoe grip', 'hydration vest', 'weak for us'], $gaps->keys()->all());   // "far away" ranks beyond position 30 for the competitor, "we rank here" is ours
        $this->assertCount(2, $gaps['trail shoe grip']->competitors);
        $this->assertSame(40, $gaps['trail shoe grip']->difficulty);
        $this->assertSame(2900, $gaps['trail shoe grip']->volume);
        $this->assertNull($gaps['hydration vest']->our_position);
        $this->assertEquals(70.0, $gaps['weak for us']->our_position);
        $this->assertGreaterThan($gaps['weak for us']->score, $gaps['trail shoe grip']->score);   // more competitors, more demand
        $this->assertSame(1, Competitor::find($a->id)->shared_keywords);                          // "we rank here"
    }

    public function test_keyword_gaps_without_provider_data_do_not_exist(): void
    {
        $project = $this->analysed();

        $this->assertSame(0, KeywordGap::where('project_id', $project->id)->count());
        $this->assertNull(Competitor::where('project_id', $project->id)->first()->keywords_found);
    }

    public function test_provider_failure_is_recorded_and_keeps_the_crawl(): void
    {
        $project = $this->newProject();
        [$a] = $this->serveCompetitorSites($this->fake());
        $c = $this->makeCompetitor($project, $a);
        $this->connectProvider($project)->fail = 'quota';
        app(CompetitorRefreshService::class)->run($project);

        $c->refresh();
        $this->assertSame('completed', $c->crawl_status);
        $this->assertSame(4, $c->pages_found);
        $this->assertStringContainsString('Keywords could not be read', (string) $c->note);
        $this->assertNull($c->keywords_found);
    }

    public function test_clusters_group_related_gaps(): void
    {
        $project = $this->analysed();
        $clusters = GapCluster::where('project_id', $project->id)->get();

        foreach (ContentGap::where('project_id', $project->id)->pluck('cluster') as $key) {
            $this->assertTrue($key === null || $clusters->contains('key', $key));
        }
    }
}
