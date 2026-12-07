<?php

namespace Tests\Feature\Audit;

use App\Enums\AnalysisStatus;
use App\Enums\Role;
use App\Events\CrawlCompleted;
use App\Jobs\Audit\AnalyzeCrawlJob;
use App\Listeners\QueueCrawlAnalysis;
use App\Models\AuditLog;
use App\Models\Crawl;
use App\Models\Issue;
use App\Notifications\CrawlAnalyzed;
use App\Services\Audit\AbstractRule;
use App\Services\Audit\AuditRunner;
use App\Services\Audit\CrawlContext;
use App\Services\Audit\RuleRegistry;
use App\Support\Queues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\BuildsAuditData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** M3.5 / M3.8: the listener, the job (queue, idempotency, failure), rule failure isolation, notifications. */
class AuditJobTest extends TestCase
{
    use BuildsAuditData, CreatesProjects, RefreshDatabase;

    private function crawlWithProblem(): Crawl
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/', ['depth' => 0, 'canonical_url' => $crawl->project->base_url.'/']);
        $this->addPage($crawl, '/broken', ['status_code' => 404]);

        return $crawl;
    }

    public function test_a_completed_crawl_queues_the_audit_on_the_crawl_queue(): void
    {
        Queue::fake();
        $crawl = $this->crawlWithProblem();

        CrawlCompleted::dispatch($crawl);

        Queue::assertPushedOn(Queues::CRAWL, AnalyzeCrawlJob::class, fn ($job) => $job->crawlId === $crawl->id);
        $this->assertSame(AnalysisStatus::Queued, $crawl->fresh()->analysis_status);
    }

    public function test_the_job_runs_the_audit_and_is_idempotent(): void
    {
        $crawl = $this->crawlWithProblem();

        (new AnalyzeCrawlJob($crawl->id))->handle(app(AuditRunner::class));
        $first = Issue::where('crawl_id', $crawl->id)->count();
        (new AnalyzeCrawlJob($crawl->id))->handle(app(AuditRunner::class));

        $this->assertGreaterThan(0, $first);
        $this->assertSame($first, Issue::where('crawl_id', $crawl->id)->count());
        $this->assertSame(AnalysisStatus::Completed, $crawl->fresh()->analysis_status);
    }

    public function test_the_job_has_retries_a_backoff_and_a_unique_id_per_crawl(): void
    {
        $job = new AnalyzeCrawlJob(5);

        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120], $job->backoff());
        $this->assertSame('analyze-5', $job->uniqueId());
        $this->assertSame(Queues::CRAWL, $job->queue);
    }

    public function test_the_job_ignores_crawls_that_are_not_completed(): void
    {
        $crawl = Crawl::factory()->forProject($this->defaultAuditProject())->running()->create();

        (new AnalyzeCrawlJob($crawl->id))->handle(app(AuditRunner::class));

        $this->assertNull($crawl->fresh()->analysis_status);
        $this->assertSame(0, Issue::count());
    }

    public function test_a_failed_job_records_a_generic_reason_without_internals(): void
    {
        $crawl = $this->crawlWithProblem();

        (new AnalyzeCrawlJob($crawl->id))->failed(new RuntimeException('SQLSTATE[HY000] secret path C:\\secret'));

        $fresh = $crawl->fresh();
        $this->assertSame(AnalysisStatus::Failed, $fresh->analysis_status);
        $this->assertStringNotContainsString('SQLSTATE', $fresh->analysis_error);
        $this->assertStringNotContainsString('secret', $fresh->analysis_error);
        $this->assertNotEmpty($fresh->analysis_error);
    }

    public function test_a_rule_that_throws_is_isolated_logged_and_recorded(): void
    {
        config(['seo.rules.catalog.TEST_EXPLODES' => ['group' => 'technical', 'severity' => 'low', 'weight' => 0.1, 'scope' => 'page']]);
        config(['seo.rules.registry' => array_merge([ExplodingRule::class], config('seo.rules.registry'))]);
        app()->forgetInstance(RuleRegistry::class);
        $crawl = $this->crawlWithProblem();

        app(AuditRunner::class)->run($crawl);

        $fresh = $crawl->fresh();
        $this->assertSame(AnalysisStatus::Completed, $fresh->analysis_status);
        $this->assertSame([['rule' => 'TEST_EXPLODES', 'error' => 'The rule could not be completed.']], $fresh->rule_errors);
        $this->assertSame(1, Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_4XX')->count(), 'the other rules still ran');
        $this->assertSame(1, Issue::where('crawl_id', $crawl->id)->where('rule_code', 'TEST_EXPLODES')->count(), 'issues found before the failure are kept');
    }

    public function test_owner_and_seo_manager_are_notified_once_with_the_critical_count(): void
    {
        Notification::fake();
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/', ['depth' => 0, 'canonical_url' => $crawl->project->base_url.'/']);
        $this->addPage($crawl, '/boom', ['status_code' => 500]);
        $manager = $this->userWithRole($crawl->project, Role::SeoManager);
        $editor = $this->userWithRole($crawl->project, Role::Editor);
        $viewer = $this->userWithRole($crawl->project, Role::Viewer);

        app(AuditRunner::class)->run($crawl);
        app(AuditRunner::class)->run($crawl);   // a re-run does not notify again

        Notification::assertSentToTimes($crawl->project->owner, CrawlAnalyzed::class, 1);
        Notification::assertSentToTimes($manager, CrawlAnalyzed::class, 1);
        Notification::assertNotSentTo($editor, CrawlAnalyzed::class);
        Notification::assertNotSentTo($viewer, CrawlAnalyzed::class);
        Notification::assertSentTo($manager, CrawlAnalyzed::class, function ($n) use ($manager) {
            $data = $n->toArray($manager);

            return $data['critical_issues'] === 1 && str_contains($data['message'], '1 critical issue');
        });
    }

    public function test_the_notification_is_stored_for_the_in_app_inbox(): void
    {
        $crawl = $this->crawlWithProblem();

        app(AuditRunner::class)->run($crawl);

        $owner = $crawl->project->owner;
        $this->assertSame(1, $owner->unreadNotifications()->count());
        $data = $owner->unreadNotifications->first()->data;
        $this->assertSame($crawl->project_id, $data['project_id']);
        $this->assertSame($crawl->id, $data['crawl_id']);
    }

    public function test_the_audit_event_is_written_once_per_run(): void
    {
        $crawl = $this->crawlWithProblem();

        app(AuditRunner::class)->run($crawl);

        $rows = AuditLog::where('event', 'audit.completed')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($crawl->project_id, $rows[0]->project_id);
        $this->assertSame($crawl->id, $rows[0]->meta['crawl_id']);
        $this->assertArrayHasKey('overall', $rows[0]->new_values);
    }

    public function test_the_audit_run_command_runs_and_validates_the_crawl(): void
    {
        $crawl = $this->crawlWithProblem();
        $running = Crawl::factory()->forProject($this->auditProject(['domain' => 'other-run.test', 'base_url' => 'https://other-run.test']))->running()->create();

        $this->artisan('audit:run', ['crawl' => $crawl->id])->assertSuccessful()->expectsOutputToContain('Health score');
        $this->artisan('audit:run', ['crawl' => $running->id])->assertFailed();
        $this->artisan('audit:run', ['crawl' => 99999])->assertFailed();
        $this->assertGreaterThan(0, Issue::where('crawl_id', $crawl->id)->count());

        Queue::fake();
        $this->artisan('audit:run', ['crawl' => $crawl->id, '--queue' => true])->assertSuccessful();
        Queue::assertPushed(AnalyzeCrawlJob::class);
    }

    public function test_listener_is_discovered_so_a_real_crawl_end_starts_the_audit(): void
    {
        Event::fake([CrawlCompleted::class]);
        Event::assertListening(CrawlCompleted::class, QueueCrawlAnalysis::class);
    }
}

/** A rule that reports one issue and then fails: used to prove that one broken rule does not stop the audit. */
class ExplodingRule extends AbstractRule
{
    public function code(): string
    {
        return 'TEST_EXPLODES';
    }

    public function title(): string
    {
        return 'Exploding test rule';
    }

    public function explanation(): string
    {
        return 'test';
    }

    public function whyItMatters(): string
    {
        return 'test';
    }

    public function howToFix(): array
    {
        return ['test'];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $page = $ctx->pages()->first();
        yield $this->forPage($page, ['details' => 'found before the failure']);

        throw new RuntimeException('boom at C:\\secret\\path');
    }
}
