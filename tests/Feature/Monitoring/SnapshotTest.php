<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Jobs\Monitoring\EvaluateAlertsJob;
use App\Jobs\Monitoring\RecheckKeyPagesJob;
use App\Jobs\Monitoring\TakeSnapshotJob;
use App\Models\Alert;
use App\Models\MetricSnapshot;
use App\Services\Monitoring\AlertEvaluator;
use App\Services\Monitoring\AlertService;
use App\Services\Monitoring\SnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsGoogleData;
use Tests\Concerns\BuildsMonitoringData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Guide M11.4 / M11.8: snapshot figures, idempotency per date, projects without Google data, backfill, scheduler and queues. */
class SnapshotTest extends TestCase
{
    use BuildsGoogleData, BuildsMonitoringData, CreatesProjects, RefreshDatabase;

    public function test_a_snapshot_holds_search_analytics_crawl_and_action_figures(): void
    {
        $p = $this->createProject();
        $day = $this->day(2);
        $this->insertSearch($p, [
            $this->searchRow($day, 'a', 'https://'.$p->domain.'/a', 30, 600, 4.0),
            $this->searchRow($day, 'b', 'https://'.$p->domain.'/b', 10, 400, 9.0),
            $this->searchRow($this->day(3), 'a', 'https://'.$p->domain.'/a', 99, 999, 1.0),   // another day
        ]);
        DB::table('analytics_metrics')->insert([
            ['project_id' => $p->id, 'date' => $day, 'kind' => 'channel', 'dimension' => 'Organic Search', 'dimension_hash' => sha1('Organic Search'), 'sessions' => 70, 'users' => 55],
            ['project_id' => $p->id, 'date' => $day, 'kind' => 'channel', 'dimension' => 'Direct', 'dimension_hash' => sha1('Direct'), 'sessions' => 40, 'users' => 30],
        ]);
        $crawl = $this->analysedCrawl($p, 77);
        $crawl->forceFill(['finished_at' => now()->subDays(5)])->save();
        $this->crawledPage($crawl, '/a');
        $this->crawledPage($crawl, '/gone', 404);
        $this->crawledPage($crawl, '/err', 503);

        $s = app(SnapshotService::class)->take($p, CarbonImmutable::parse($day));
        $this->assertSame([40, 1000, 6.0, 70, 55, 77, 1, 1], [$s->clicks, $s->impressions, $s->avg_position, $s->sessions, $s->organic_users, $s->health_score, $s->errors_404, $s->errors_5xx]);
        $this->assertEqualsWithDelta(0.04, $s->ctr, 0.0001);
    }

    public function test_snapshots_are_idempotent_per_day_and_pick_up_late_data(): void
    {
        $p = $this->createProject();
        $day = CarbonImmutable::parse($this->day(1));
        app(SnapshotService::class)->take($p, $day);
        $this->assertNull(MetricSnapshot::query()->sole()->clicks, 'no Search Console data yet: null, not 0');

        $this->insertSearch($p, [$this->searchRow($day->toDateString(), 'a', 'https://'.$p->domain.'/a', 12, 100, 3.0)]);   // arrives late
        app(SnapshotService::class)->take($p, $day);
        $this->assertSame(1, MetricSnapshot::query()->count());
        $this->assertSame(12, MetricSnapshot::query()->sole()->clicks);
    }

    public function test_a_project_without_google_still_gets_health_and_error_figures(): void
    {
        $p = $this->createProject();
        $crawl = $this->analysedCrawl($p, 64);
        $this->crawledPage($crawl, '/x', 404);
        $s = app(SnapshotService::class)->take($p, CarbonImmutable::now());
        $this->assertNull($s->clicks);
        $this->assertNull($s->sessions);
        $this->assertSame(64, $s->health_score);
        $this->assertSame(1, $s->errors_404);
    }

    public function test_backfill_and_the_daily_job(): void
    {
        $p = $this->createProject();
        $this->artisan('monitor:backfill', ['project' => $p->id, '--days' => 10])->assertSuccessful();
        $this->assertSame(10, MetricSnapshot::query()->where('project_id', $p->id)->count());
        $this->artisan('monitor:backfill', ['project' => $p->id, '--days' => 10])->assertSuccessful();
        $this->assertSame(10, MetricSnapshot::query()->where('project_id', $p->id)->count());

        $unverified = $this->createProject(verified: false);
        (new TakeSnapshotJob($unverified->id))->handle(app(SnapshotService::class));
        $this->assertSame(0, MetricSnapshot::query()->where('project_id', $unverified->id)->count());
    }

    public function test_commands_queue_one_job_per_verified_project_on_the_right_queues(): void
    {
        Queue::fake();
        $a = $this->createProject();
        $this->createProject();
        $this->createProject(verified: false);
        $this->artisan('monitor:snapshot')->assertSuccessful();
        Queue::assertPushedOn('default', TakeSnapshotJob::class);
        Queue::assertPushed(TakeSnapshotJob::class, 2);
        $this->artisan('monitor:check-key-pages', ['--project' => $a->id])->assertSuccessful();
        Queue::assertPushedOn('crawl', RecheckKeyPagesJob::class);
        Queue::assertPushed(RecheckKeyPagesJob::class, 1);
        $this->artisan('monitor:evaluate-alerts')->assertSuccessful();
        Queue::assertPushed(EvaluateAlertsJob::class, 2);
    }

    public function test_the_schedule_has_every_monitoring_entry(): void
    {
        Artisan::call('schedule:list');
        $out = Artisan::output();
        foreach (['monitor:snapshot', 'monitor:check-key-pages', 'monitor:recheck-actions', 'monitor:evaluate-alerts', 'verification:run-due', 'alerts:send-digests', 'alerts:prune'] as $cmd) {
            $this->assertStringContainsString($cmd, $out);
        }
    }

    public function test_prune_keeps_open_alerts_and_deletes_old_resolved_ones(): void
    {
        $p = $this->createProject();
        $svc = app(AlertService::class);
        $old = $svc->raise($p, AlertType::CrawlFailed, AlertSeverity::Warning, 't', 'm', [], 'old');
        $open = $svc->raise($p, AlertType::CrawlFailed, AlertSeverity::Warning, 't', 'm', [], 'open');
        $svc->resolve($old, $p->owner);
        $old->forceFill(['resolved_at' => now()->subDays(400)])->save();
        $this->artisan('alerts:prune')->assertSuccessful();
        $this->assertNull($old->fresh());
        $this->assertNotNull($open->fresh());
    }

    public function test_demo_seed_snapshots_produce_a_traffic_drop_alert(): void
    {
        $p = $this->createProject();
        $this->artisan('demo:seed-snapshots', ['project' => $p->id])->assertSuccessful();
        app(AlertEvaluator::class)->evaluate($p);
        $this->assertSame(1, Alert::query()->where('project_id', $p->id)->where('type', 'traffic_drop')->count());
    }
}
