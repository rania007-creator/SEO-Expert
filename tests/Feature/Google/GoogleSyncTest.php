<?php

namespace Tests\Feature\Google;

use App\Enums\IntegrationStatus;
use App\Jobs\Google\SyncGoogleDataJob;
use App\Models\SyncRun;
use App\Services\Google\GoogleApiException;
use App\Services\Google\GoogleSyncService;
use App\Services\Google\QuotaExceededException;
use App\Services\Google\TokenRevokedException;
use App\Support\Queues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsGoogleData;
use Tests\TestCase;

/** M5.7 / TC-11: backfill, incremental sync without duplicates, overlap, pagination, quota, partial failure, GA import, job. */
class GoogleSyncTest extends TestCase
{
    use BuildsGoogleData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.sync.backfill_days' => 10, 'seo.sync.chunk_days' => 7, 'seo.sync.overlap_days' => 3]);
        $this->fakeSearch()->reset();
        $this->fakeAnalytics()->reset();
    }

    private function sync($integration, string $type = 'auto')
    {
        return app(GoogleSyncService::class)->sync($integration, null, $type);
    }

    public function test_first_sync_backfills_and_records_a_run(): void
    {
        $integration = $this->connectedIntegration();
        $page = 'https://example-shop.com/running-shoes/';
        $this->fakeSearch()->rows = [
            $this->searchRow($this->day(10), 'Running Shoes', $page, 5, 100, 4.0),
            $this->searchRow($this->day(6), 'running shoes', $page, 7, 120, 3.0),
            $this->searchRow($this->day(3), 'örtliche laufschuhe 👟', $page, 2, 30, 8.0, 'deu', 'desktop'),
            $this->searchRow($this->day(40), 'too old', $page, 9, 90, 1.0),    // outside the 10 day backfill
        ];

        $run = $this->sync($integration)->run;

        $this->assertSame(SyncRun::SUCCESS, $run->status);
        $this->assertSame('backfill', $run->type);
        $this->assertSame(3, $run->rows_search);
        $this->assertSame(2, $run->chunks_total);
        $this->assertSame(2, $run->chunks_done);
        $this->assertSame(3, DB::table('search_metrics')->where('project_id', $integration->project_id)->count());
        $this->assertSame($this->day(2), $integration->refresh()->search_synced_through->toDateString());
        $this->assertNotNull($integration->last_synced_at);
        $this->assertSame('örtliche laufschuhe 👟', DB::table('search_metrics')->where('country', 'DEU')->value('query'));
    }

    public function test_second_sync_imports_only_new_days_and_creates_no_duplicates(): void
    {
        $integration = $this->connectedIntegration();
        $page = 'https://example-shop.com/';
        $this->fakeSearch()->rows = [$this->searchRow($this->day(8), 'shoes', $page, 5, 100, 4.0), $this->searchRow($this->day(4), 'shoes', $page, 6, 100, 4.0)];
        $this->sync($integration);
        $calls = count($this->fakeSearch()->calls);

        $this->fakeSearch()->rows[] = $this->searchRow($this->day(2), 'shoes', $page, 9, 100, 4.0);
        $run = $this->sync($integration)->run;

        $this->assertSame('incremental', $run->type);
        $this->assertSame($this->day(2), $integration->refresh()->search_synced_through->toDateString());
        $this->assertSame(3, DB::table('search_metrics')->count());
        // The second run asks Google only for the overlap window (newest imported day - 3 days), not the 10 days again.
        $secondRunCalls = array_slice($this->fakeSearch()->calls, $calls);
        $this->assertSame($this->day(5), min(array_column($secondRunCalls, 'startDate')));

        // Running it a third time changes nothing (idempotent).
        $this->sync($integration);
        $this->assertSame(3, DB::table('search_metrics')->count());
    }

    public function test_the_overlap_updates_rows_that_google_corrected(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->rows = [$this->searchRow($this->day(3), 'shoes', 'https://example-shop.com/', 5, 100, 4.0)];
        $this->sync($integration);

        $this->fakeSearch()->rows = [$this->searchRow($this->day(3), 'shoes', 'https://example-shop.com/', 8, 120, 3.5)];
        $this->sync($integration);

        $row = DB::table('search_metrics')->first();
        $this->assertSame(1, DB::table('search_metrics')->count());
        $this->assertSame(8, (int) $row->clicks);
        $this->assertSame(120, (int) $row->impressions);
        $this->assertEqualsWithDelta(8 / 120, (float) $row->ctr, 1e-9);
    }

    public function test_more_rows_than_one_page_are_all_fetched(): void
    {
        config(['seo.sync.page_size' => 2, 'seo.sync.backfill_days' => 5]);
        $integration = $this->connectedIntegration();
        foreach (range(1, 5) as $i) {
            $this->fakeSearch()->rows[] = $this->searchRow($this->day(3), "query $i", 'https://example-shop.com/', $i, 50, 5.0);
        }

        $this->sync($integration);

        $this->assertSame(5, DB::table('search_metrics')->count());
        $starts = collect($this->fakeSearch()->calls)->where('dimensions', ['date', 'query', 'page', 'country', 'device'])->pluck('startRow')->all();
        $this->assertSame([0, 2, 4], $starts);
    }

    public function test_search_appearance_is_stored_apart_from_the_main_report(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->rows = [
            $this->searchRow($this->day(3), 'shoes', 'https://example-shop.com/', 5, 100, 4.0),
            ['date' => $this->day(3), 'searchAppearance' => 'FAQ rich results', 'clicks' => 2, 'impressions' => 20, 'position' => 6.0],
        ];

        $this->sync($integration);

        $this->assertSame(1, DB::table('search_metrics')->where('search_appearance', '')->count());
        $this->assertSame(2, (int) DB::table('search_metrics')->where('search_appearance', 'FAQ rich results')->value('clicks'));
    }

    public function test_quota_error_keeps_progress_asks_for_a_delayed_retry_and_resumes(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->rows = [$this->searchRow($this->day(8), 'a', 'https://example-shop.com/', 1, 10, 3.0), $this->searchRow($this->day(3), 'b', 'https://example-shop.com/', 1, 10, 3.0)];
        // chunk 1 = 1 main + 7 appearance calls; the 9th call is the first call of chunk 2.
        $this->fakeSearch()->failAt = [9 => new QuotaExceededException(300)];

        $outcome = $this->sync($integration);

        $this->assertSame(300, $outcome->retryAfter);
        $this->assertSame(SyncRun::PARTIAL, $outcome->run->status);
        $this->assertSame(1, $outcome->run->chunks_done);
        $this->assertSame(1, DB::table('search_metrics')->count());
        $this->assertNotNull($outcome->run->error);

        // The next run resumes at the failed chunk and finishes.
        $second = $this->sync($integration);
        $this->assertSame(SyncRun::SUCCESS, $second->run->status);
        $this->assertSame(2, DB::table('search_metrics')->count());
    }

    public function test_a_failure_on_the_first_chunk_is_recorded_as_failed_and_nothing_advances(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->failures = [new GoogleApiException('Google is temporarily unavailable.', 503, true)];

        $outcome = $this->sync($integration);

        $this->assertSame(SyncRun::FAILED, $outcome->run->status);
        $this->assertNull($integration->refresh()->search_synced_through);
        $this->assertNotNull($outcome->retryAfter);
        $this->assertStringContainsString('temporarily unavailable', (string) $integration->last_error);
    }

    public function test_a_revoked_token_stops_the_sync(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->failures = [new TokenRevokedException];

        $outcome = $this->sync($integration);

        $this->assertSame(SyncRun::FAILED, $outcome->run->status);
        $this->assertNull($outcome->retryAfter);
        $this->assertCount(1, $this->fakeSearch()->calls);   // it did not try the other chunks
    }

    public function test_a_permission_error_marks_the_integration_as_error(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->failures = [GoogleApiException::permission('this property')];

        $this->sync($integration);

        $this->assertSame(IntegrationStatus::Error, $integration->refresh()->status);
    }

    public function test_analytics_data_is_imported_in_four_reports(): void
    {
        $integration = $this->connectedIntegration();
        $integration->forceFill(['meta' => $integration->meta + ['ga_property' => ['id' => 'properties/318204455', 'name' => 'Example Shop GA4']]])->save();
        $this->fakeAnalytics()->rows = [
            ['date' => $this->day(4), 'landingPage' => '/running-shoes/', 'sessionDefaultChannelGroup' => 'Organic Search', 'sessionSourceMedium' => 'google / organic', 'sessions' => 40, 'totalUsers' => 33, 'engagedSessions' => 25, 'keyEvents' => 2],
            ['date' => $this->day(4), 'landingPage' => '/', 'sessionDefaultChannelGroup' => 'Direct', 'sessionSourceMedium' => '(direct) / (none)', 'sessions' => 99, 'totalUsers' => 90, 'engagedSessions' => 50, 'keyEvents' => 0],
        ];

        $run = $this->sync($integration)->run;

        $this->assertSame(SyncRun::SUCCESS, $run->status);
        $total = DB::table('analytics_metrics')->where('kind', 'total')->first();
        $this->assertSame(40, (int) $total->sessions);                       // organic only: the Direct visit is not counted
        $this->assertSame(1, DB::table('analytics_metrics')->where('kind', 'landing')->count());
        $this->assertSame(2, DB::table('analytics_metrics')->where('kind', 'channel')->count());   // all channels, for context
        $this->assertEqualsWithDelta(0.625, (float) $total->engagement_rate, 1e-9);
        $this->assertSame($this->day(2), $integration->refresh()->analytics_synced_through->toDateString());
    }

    public function test_analytics_is_skipped_without_a_property_or_without_the_scope(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeAnalytics()->rows = [['date' => $this->day(4), 'sessions' => 5]];

        $this->sync($integration);

        $this->assertSame([], $this->fakeAnalytics()->calls);
        $this->assertSame(0, DB::table('analytics_metrics')->count());
    }

    public function test_sync_is_paused_for_unverified_revoked_or_unconfigured_connections(): void
    {
        $service = app(GoogleSyncService::class);
        $integration = $this->connectedIntegration();
        $this->assertTrue($service->canSync($integration));

        $integration->project->forceFill(['verified_at' => null])->save();
        $this->assertFalse($service->canSync($integration->refresh()), 'unverified project');

        $integration->project->forceFill(['verified_at' => now()])->save();
        $integration->forceFill(['status' => IntegrationStatus::Revoked])->save();
        $this->assertFalse($service->canSync($integration->refresh()->load('project')), 'revoked');

        $integration->forceFill(['status' => IntegrationStatus::Connected, 'property_identifier' => null])->save();
        $this->assertFalse($service->canSync($integration->refresh()->load('project')), 'no property');
    }

    public function test_the_job_uses_the_sync_queue_backs_off_and_never_overlaps(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration();

        SyncGoogleDataJob::dispatch($integration->id);

        Queue::assertPushedOn(Queues::SYNC, SyncGoogleDataJob::class);
        $job = new SyncGoogleDataJob($integration->id);
        $this->assertSame([60, 300, 900, 1800], $job->backoff());
        $this->assertInstanceOf(WithoutOverlapping::class, $job->middleware()[0]);
        $this->assertGreaterThan(1, $job->tries);
    }

    public function test_the_job_imports_data_and_records_the_run(): void
    {
        $integration = $this->connectedIntegration();
        $this->fakeSearch()->rows = [$this->searchRow($this->day(3), 'shoes', 'https://example-shop.com/', 5, 100, 4.0)];
        $run = SyncRun::create(['integration_id' => $integration->id, 'project_id' => $integration->project_id, 'type' => 'manual', 'status' => SyncRun::QUEUED]);

        (new SyncGoogleDataJob($integration->id, $run->id))->handle(app(GoogleSyncService::class));

        $run->refresh();
        $this->assertSame(SyncRun::SUCCESS, $run->status);
        $this->assertSame(1, $run->rows_search);
        $this->assertNotNull($run->started_at);
        $this->assertNotNull($run->finished_at);
    }

    public function test_the_job_does_nothing_when_syncing_is_paused(): void
    {
        $integration = $this->connectedIntegration();
        $integration->project->forceFill(['verified_at' => null])->save();
        $run = SyncRun::create(['integration_id' => $integration->id, 'project_id' => $integration->project_id, 'type' => 'manual', 'status' => SyncRun::QUEUED]);

        (new SyncGoogleDataJob($integration->id, $run->id))->handle(app(GoogleSyncService::class));

        $this->assertSame([], $this->fakeSearch()->calls);
        $this->assertSame(SyncRun::FAILED, $run->refresh()->status);
        $this->assertStringContainsString('paused', (string) $run->error);
    }

    public function test_a_failed_job_records_a_user_visible_reason_without_internals(): void
    {
        $integration = $this->connectedIntegration();
        $run = SyncRun::create(['integration_id' => $integration->id, 'project_id' => $integration->project_id, 'type' => 'manual', 'status' => SyncRun::RUNNING]);

        (new SyncGoogleDataJob($integration->id, $run->id))->failed(new \RuntimeException('SQLSTATE[HY000] secret path C:\\app'));

        $run->refresh();
        $this->assertSame(SyncRun::FAILED, $run->status);
        $this->assertStringNotContainsString('SQLSTATE', (string) $run->error);
    }

    public function test_the_scheduled_command_queues_one_job_per_usable_connection(): void
    {
        Queue::fake();
        $good = $this->connectedIntegration();
        $this->connectedIntegration($this->createProject(attributes: ['domain' => 'no-property.test', 'base_url' => 'https://no-property.test']), withProperty: false);
        $this->connectedIntegration($this->createProject(attributes: ['domain' => 'revoked.test', 'base_url' => 'https://revoked.test']), ['status' => IntegrationStatus::Revoked]);
        $unverified = $this->createProject(verified: false, attributes: ['domain' => 'unverified.test', 'base_url' => 'https://unverified.test']);
        $this->connectedIntegration($unverified);

        $this->artisan('google:sync')->assertSuccessful();

        Queue::assertPushed(SyncGoogleDataJob::class, 1);
        Queue::assertPushed(SyncGoogleDataJob::class, fn ($j) => $j->integrationId === $good->id);
    }
}
