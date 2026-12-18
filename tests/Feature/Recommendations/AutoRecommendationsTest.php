<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendations;

use App\Enums\AnalysisStatus;
use App\Jobs\Ai\GenerateRecommendationsJob;
use App\Jobs\Audit\AnalyzeCrawlJob;
use App\Models\Crawl;
use App\Models\Recommendation;
use App\Services\Ai\AutoRecommendations;
use App\Services\Ai\IntentLabeler;
use App\Services\Ai\InternalLinkSuggester;
use App\Services\Ai\RecommendationService;
use App\Services\Ai\RecommendationSubjects;
use App\Services\Audit\AuditRunner;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsAiData;
use Tests\TestCase;

/** M8.6: the recommendation run is queued after a crawl AND its audit completed, once per crawl, never for a failed crawl. */
class AutoRecommendationsTest extends TestCase
{
    use BuildsAiData, RefreshDatabase;

    private function analysed(Crawl $crawl): Crawl
    {
        $crawl->update(['analysis_status' => AnalysisStatus::Completed->value, 'analyzed_at' => now()]);

        return $crawl->fresh();
    }

    public function test_a_completed_and_analysed_crawl_queues_one_run_on_the_ai_queue(): void
    {
        Queue::fake();
        [$project, $crawl] = $this->projectWithIssues();

        $queued = app(AutoRecommendations::class)->afterAnalysis($this->analysed($crawl));

        $this->assertTrue($queued);
        Queue::assertPushedOn('ai', GenerateRecommendationsJob::class, fn ($j) => $j->projectId === $project->id && $j->userId === null && $j->onlyHash === null);
        Queue::assertPushed(GenerateRecommendationsJob::class, 1);
        $this->assertDatabaseHas('audit_logs', ['event' => 'ai.recommendations_auto_requested', 'project_id' => $project->id]);
    }

    public function test_a_failed_or_unfinished_crawl_or_failed_analysis_queues_nothing(): void
    {
        Queue::fake();
        [, $crawl] = $this->projectWithIssues();
        $svc = app(AutoRecommendations::class);

        $crawl->update(['status' => 'failed', 'analysis_status' => AnalysisStatus::Completed->value]);
        $this->assertFalse($svc->afterAnalysis($crawl));

        $crawl->update(['status' => 'running']);
        $this->assertFalse($svc->afterAnalysis($crawl));

        $crawl->update(['status' => 'completed', 'analysis_status' => AnalysisStatus::Failed->value]);
        $this->assertFalse($svc->afterAnalysis($crawl));
        $crawl->update(['analysis_status' => AnalysisStatus::Running->value]);
        $this->assertFalse($svc->afterAnalysis($crawl));

        Queue::assertNothingPushed();
    }

    public function test_processing_the_same_crawl_twice_queues_once_and_never_duplicates_recommendations(): void
    {
        Queue::fake();
        [$project, $crawl] = $this->projectWithIssues();
        $crawl = $this->analysed($crawl);
        $svc = app(AutoRecommendations::class);

        $this->assertTrue($svc->afterAnalysis($crawl));
        $this->assertFalse($svc->afterAnalysis($crawl));
        Queue::assertPushed(GenerateRecommendationsJob::class, 1);

        // Even if two runs did execute (a manual run next to the automatic one), one subject keeps one recommendation.
        (new GenerateRecommendationsJob($project->id))->handle(...$this->handleArgs());
        (new GenerateRecommendationsJob($project->id))->handle(...$this->handleArgs());
        $this->assertSame(1, Recommendation::query()->where('project_id', $project->id)->count());
    }

    public function test_an_unverified_project_and_an_older_crawl_are_skipped(): void
    {
        Queue::fake();
        [$project, $old] = $this->projectWithIssues();
        $old = $this->analysed($old);
        $this->completedCrawl($project);   // a newer completed crawl exists: advice reads the latest one
        $this->assertFalse(app(AutoRecommendations::class)->afterAnalysis($old));

        $other = $this->createProject(verified: false);
        $crawl = $this->analysed($this->completedCrawl($other));
        $this->assertFalse(app(AutoRecommendations::class)->afterAnalysis($crawl));
        Queue::assertNothingPushed();
    }

    public function test_a_queueing_failure_never_reaches_the_crawl_and_can_be_retried(): void
    {
        [$project, $crawl] = $this->projectWithIssues();
        $crawl = $this->analysed($crawl);
        $this->mock(Dispatcher::class)->shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('queue down'));

        $this->assertFalse(app(AutoRecommendations::class)->afterAnalysis($crawl));

        // The guard was released, so the next processing of the same crawl (a job retry) can queue it.
        $this->assertFalse(Cache::has('ai-auto-run:'.$crawl->id));
    }

    public function test_the_audit_job_triggers_the_run_without_waiting_for_it(): void
    {
        Queue::fake();
        $project = $this->createProject();
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/a', ['title' => '', 'is_indexable' => true, 'status_code' => 200]);

        (new AnalyzeCrawlJob($crawl->id))->handle(app(AuditRunner::class), app(AutoRecommendations::class));

        $this->assertSame(AnalysisStatus::Completed, $crawl->fresh()->analysis_status);
        Queue::assertPushedOn('ai', GenerateRecommendationsJob::class);
        $this->assertSame(0, Recommendation::query()->count(), 'the crawl job only queues; the run itself happens on the ai queue');
    }

    public function test_an_audit_that_throws_queues_no_run(): void
    {
        Queue::fake();
        $project = $this->createProject();
        $crawl = $this->completedCrawl($project);
        $runner = $this->mock(AuditRunner::class);
        $runner->shouldReceive('run')->andThrow(new \RuntimeException('boom'));

        try {
            (new AnalyzeCrawlJob($crawl->id))->handle($runner, app(AutoRecommendations::class));
            $this->fail('the exception must reach the queue so the job is retried');
        } catch (\RuntimeException) {
        }
        Queue::assertNothingPushed();
    }

    /** @return list<object> */
    private function handleArgs(): array
    {
        return [app(RecommendationService::class), app(InternalLinkSuggester::class), app(IntentLabeler::class), app(RecommendationSubjects::class)];
    }
}
