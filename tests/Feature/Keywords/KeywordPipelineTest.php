<?php

declare(strict_types=1);

namespace Tests\Feature\Keywords;

use App\Jobs\Google\SyncGoogleDataJob;
use App\Jobs\Keywords\DetectOpportunitiesJob;
use App\Models\Keyword;
use App\Models\Opportunity;
use App\Services\Google\GoogleSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsKeywordData;
use Tests\TestCase;

/** M6.2, M6.3, M6.5: search data becomes keywords, ranking history and opportunities that match a hand-verified fixture. */
class KeywordPipelineTest extends TestCase
{
    use BuildsKeywordData, RefreshDatabase;

    public function test_gsc_queries_above_min_impressions_become_keywords_with_current_figures(): void
    {
        $project = $this->newProject();
        $this->seedOpportunityDataset($project);
        $this->runPipeline($project);

        $this->assertSame(6, Keyword::where('project_id', $project->id)->count());   // "tiny kw" (28 impressions) is below the minimum of 50
        $k = Keyword::where('normalized', 'quick win kw')->first();
        $this->assertSame('gsc', $k->source);
        $this->assertTrue($k->is_tracked);
        $this->assertSame(28, $k->current_clicks);
        $this->assertSame(1008, $k->current_impressions);
        $this->assertSame(8.0, $k->current_position);
        $this->assertSame(1008, $k->previous_impressions);
        $this->assertSame('https://example-shop.com/a', $k->best_url);
        $this->assertSame($this->day(2), $k->last_seen_at->toDateString());
    }

    public function test_opportunities_match_the_hand_verified_fixture(): void
    {
        $project = $this->newProject();
        $this->seedOpportunityDataset($project);
        $this->runPipeline($project);

        $expected = json_decode((string) file_get_contents(base_path('tests/Fixtures/keywords/expected-opportunities.json')), true)['opportunities'];
        $actual = Opportunity::where('project_id', $project->id)->orderBy('type')->get();
        $this->assertSame(collect($expected)->map(fn ($e) => $e['type'].'|'.$e['query'])->sort()->values()->all(), $actual->map(fn ($o) => $o->type.'|'.$o->query)->sort()->values()->all());
        foreach ($expected as $e) {
            $o = $actual->first(fn ($o) => $o->type === $e['type']);
            $this->assertSame($e['gain'], $o->gain, $e['type'].' gain');
            isset($e['score']) && $this->assertSame($e['score'], $o->score, $e['type'].' score');
            isset($e['priority']) && $this->assertSame($e['priority'], $o->priority, $e['type'].' priority');
            $this->assertNotNull($o->keyword_id);
            $this->assertNotSame('', $o->evidence);
        }
        $this->assertCount(2, Opportunity::where('type', 'cannibalization')->first()->metrics['urls']);
    }

    public function test_pipeline_is_idempotent_no_duplicate_keywords_rankings_or_opportunities(): void
    {
        $project = $this->newProject();
        $this->seedOpportunityDataset($project);
        $this->runPipeline($project);
        $counts = [Keyword::count(), DB::table('keyword_rankings')->count(), Opportunity::count()];
        $this->assertSame(6 * 56, $counts[1]);   // one row per tracked keyword and day with impressions (both windows)
        $this->runPipeline($project);
        $this->assertSame($counts, [Keyword::count(), DB::table('keyword_rankings')->count(), Opportunity::count()]);
    }

    public function test_opportunity_disappears_when_it_is_no_longer_detected(): void
    {
        $project = $this->newProject();
        $this->seedOpportunityDataset($project);
        $this->runPipeline($project);
        $this->assertSame(1, Opportunity::where('type', 'quick_win')->count());

        DB::table('search_metrics')->where('query', 'quick win kw')->update(['position' => 2.0]);
        $this->runPipeline($project);
        $this->assertSame(0, Opportunity::where('type', 'quick_win')->count());
    }

    public function test_manual_keywords_get_figures_and_are_not_duplicated_by_search_data(): void
    {
        $project = $this->newProject();
        $this->seedOpportunityDataset($project);
        Keyword::create(['project_id' => $project->id, 'keyword' => 'Quick Win KW', 'normalized' => 'quick win kw', 'source' => 'manual', 'tags' => ['mine']]);
        $this->runPipeline($project);

        $this->assertSame(1, Keyword::where('normalized', 'quick win kw')->count());
        $k = Keyword::where('normalized', 'quick win kw')->first();
        $this->assertSame('manual', $k->source);
        $this->assertSame(1008, $k->current_impressions);
    }

    public function test_keyword_without_impressions_has_no_position_and_no_invented_history(): void
    {
        $project = $this->newProject();
        $this->seedOpportunityDataset($project);
        Keyword::create(['project_id' => $project->id, 'keyword' => 'never searched', 'normalized' => 'never searched', 'source' => 'manual']);
        $this->runPipeline($project);

        $k = Keyword::where('normalized', 'never searched')->first();
        $this->assertNull($k->current_position);
        $this->assertSame(0, DB::table('keyword_rankings')->where('keyword_id', $k->id)->count());
    }

    public function test_untracked_keywords_get_no_ranking_rows_and_auto_track_limit_applies(): void
    {
        config(['seo.keywords.auto_track_limit' => 2]);
        $project = $this->newProject();
        $this->seedOpportunityDataset($project);
        $this->runPipeline($project);

        $this->assertSame(2, Keyword::where('is_tracked', true)->count());
        $this->assertSame(0, DB::table('keyword_rankings')->whereIn('keyword_id', Keyword::where('is_tracked', false)->pluck('id'))->count());
    }

    public function test_project_without_search_data_is_a_harmless_no_op(): void
    {
        $project = $this->newProject();
        $this->assertSame(['created' => 0, 'updated' => 0, 'snapshots' => 0, 'opportunities' => 0], $this->runPipeline($project));
    }

    public function test_a_keyword_ranking_for_twenty_urls_lists_them_all_and_flags_cannibalization(): void
    {
        $project = $this->newProject();
        for ($i = 1; $i <= 20; $i++) {
            $this->seedQuery($project, 'many urls kw', "https://example-shop.com/p{$i}", 0, 2, 12.0 + $i / 10, [0, 2, 12.0]);
        }
        $this->runPipeline($project);
        $k = Keyword::where('normalized', 'many urls kw')->first();
        $this->actingAs($project->owner)->getJson("/projects/{$project->id}/keywords/{$k->id}")->assertOk()->assertJsonCount(20, 'urls');
        $this->assertSame(1, Opportunity::where('type', 'cannibalization')->count());
    }

    public function test_successful_google_sync_job_queues_the_keyword_pipeline(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->reset();
        $this->fakeAnalytics()->reset();
        $this->fakeSearch()->rows = [$this->searchRow($this->day(3), 'a query', 'https://example-shop.com/', 5, 100, 4.0)];
        Bus::fake([DetectOpportunitiesJob::class]);

        (new SyncGoogleDataJob($integration->id))->handle(app(GoogleSyncService::class));

        Bus::assertDispatched(DetectOpportunitiesJob::class, fn ($j) => $j->projectId === $integration->project_id);
    }

    public function test_commands_queue_refresh_and_seed_demo_data_only_into_empty_projects(): void
    {
        Bus::fake([DetectOpportunitiesJob::class]);
        $project = $this->newProject();
        $this->seedQuery($project, 'a kw', 'https://example-shop.com/', 1, 10, 5.0);
        $this->artisan('keywords:refresh')->assertSuccessful();
        Bus::assertDispatched(DetectOpportunitiesJob::class, 1);

        $this->artisan('demo:seed-search-data', ['project' => $project->id])->assertFailed();   // has data

        $empty = $this->createProject(attributes: ['domain' => 'empty-shop.com', 'base_url' => 'https://empty-shop.com']);
        $this->artisan('demo:seed-search-data', ['project' => $empty->id])->assertSuccessful();
        $this->assertGreaterThan(10, Keyword::where('project_id', $empty->id)->count());
        $this->assertSame(['quick_win', 'low_ctr', 'declining', 'rising', 'cannibalization'], collect(['quick_win', 'low_ctr', 'declining', 'rising', 'cannibalization'])->filter(fn ($t) => Opportunity::where('project_id', $empty->id)->where('type', $t)->exists())->values()->all());
    }
}
