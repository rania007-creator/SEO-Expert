<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\ActionStatus;
use App\Enums\Role;
use App\Events\CrawlCompleted;
use App\Jobs\Dashboard\RefreshDashboardSummaryJob;
use App\Models\Crawl;
use App\Models\DashboardSummary;
use App\Models\SyncRun;
use App\Models\User;
use App\Providers\ReportingServiceProvider;
use App\Services\Dashboard\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\BuildsGoogleData;
use Tests\Concerns\BuildsMonitoringData;
use Tests\Concerns\BuildsReportData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 12 SEO dashboard (M12.2, M12.3): stored summary, the numbers, gaps, chart endpoint, refresh triggers and their isolation. */
class SeoDashboardTest extends TestCase
{
    use BuildsActions, BuildsGoogleData, BuildsMonitoringData, BuildsReportData, CreatesProjects, RefreshDatabase;

    public function test_summary_numbers_come_from_the_project_data(): void
    {
        [$project] = $this->reportProject();
        $sd = $this->actingAs($this->userWithRole($project, Role::Viewer))->getJson(route('seo-dashboard.data', $project))->assertOk()->json();

        $expected = (int) DB::table('search_metrics')->where('project_id', $project->id)->whereBetween('date', [$this->day(28), $this->day(1)])->sum('clicks');
        $this->assertSame('data', $sd['state']);
        $this->assertSame($this->day(1), $sd['meta']['data_through']);
        $this->assertSame($expected, $sd['performance']['28']['current']['clicks']);
        $this->assertSame(72, $sd['health']['score']);
        $this->assertSame(['critical' => 2, 'important' => 1, 'opportunity' => 0], array_intersect_key($sd['issues'], array_flip(['critical', 'important', 'opportunity'])));
        $this->assertSame('TITLE_MISSING', $sd['issues']['top'][0]['code']);
        $this->assertSame(3, collect($sd['summary'])->firstWhere('key', 'pages')['value']);
        $this->assertCount(180, $sd['daily']);
        $this->assertFalse($sd['can_manage']);
        $this->assertTrue(DashboardSummary::query()->where('project_id', $project->id)->exists(), 'The summary is stored in dashboard_summaries.');
    }

    public function test_a_day_without_data_is_a_gap_not_a_zero(): void
    {
        [$project] = $this->reportProject();
        DB::table('search_metrics')->where('project_id', $project->id)->where('date', $this->day(3))->delete();

        $daily = collect(app(DashboardService::class)->compute($project)['daily'])->keyBy('date');
        $this->assertNull($daily[$this->day(3)]['clicks']);
        $this->assertNull($daily[$this->day(3)]['position']);
        $this->assertGreaterThan(0, $daily[$this->day(2)]['clicks']);
    }

    public function test_the_stored_summary_is_used_until_it_is_refreshed(): void
    {
        [$project] = $this->reportProject();
        $first = $this->actingAs($project->owner)->getJson(route('seo-dashboard.data', $project))->json('performance.28.current.clicks');
        DB::table('search_metrics')->where('project_id', $project->id)->where('date', $this->day(1))->update(['clicks' => 1000]);

        $this->assertSame($first, $this->actingAs($project->owner)->getJson(route('seo-dashboard.data', $project))->json('performance.28.current.clicks'));
        $after = $this->actingAs($project->owner)->postJson(route('seo-dashboard.refresh', $project))->assertOk()->json('performance.28.current.clicks');
        $this->assertGreaterThan($first, $after);
    }

    public function test_an_audit_finished_after_the_stored_summary_is_picked_up_without_an_event(): void
    {
        [$project] = $this->reportProject();
        $this->assertSame(72, app(DashboardService::class)->summary($project)['health']['score']);

        $this->travel(5)->minutes();
        $newer = $this->analysedCrawl($project, 85);
        Crawl::whereKey($newer->id)->update(['analyzed_at' => now()]); // the way Module 4's AuditRunner finishes an analysis (no model event)

        $this->assertSame(85, app(DashboardService::class)->summary($project)['health']['score']);
    }

    public function test_trend_endpoint_presets_custom_ranges_and_validation(): void
    {
        [$project] = $this->reportProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $t = $this->actingAs($viewer)->getJson(route('seo-dashboard.trend', [$project, 'range' => 7]))->assertOk()->json();
        $this->assertSame([$this->day(7), $this->day(1)], [$t['from'], $t['to']]);
        $this->assertCount(7, $t['daily']);
        $c = $this->actingAs($viewer)->getJson(route('seo-dashboard.trend', [$project, 'from' => $this->day(40), 'to' => $this->day(31)]))->assertOk()->json();
        $this->assertCount(10, $c['daily']);
        $this->assertSame($this->day(50), $c['previous_from']);

        $this->actingAs($viewer)->getJson(route('seo-dashboard.trend', [$project, 'range' => 5]))->assertJsonValidationErrors('range');
        $this->actingAs($viewer)->getJson(route('seo-dashboard.trend', [$project, 'from' => $this->day(1), 'to' => $this->day(9)]))->assertJsonValidationErrors('to');
        $this->actingAs($viewer)->getJson(route('seo-dashboard.trend', [$project, 'from' => $this->day(1), 'to' => now()->addDay()->toDateString()]))->assertJsonValidationErrors('to');
        $this->actingAs($viewer)->getJson(route('seo-dashboard.trend', [$project, 'from' => $this->day(500), 'to' => $this->day(1)]))->assertJsonValidationErrors('to');
        $this->actingAs(User::factory()->create())->getJson(route('seo-dashboard.trend', $project))->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson(route('seo-dashboard.refresh', $project))->assertNotFound();
    }

    public function test_empty_project(): void
    {
        $project = $this->createProject();
        $sd = $this->actingAs($project->owner)->getJson(route('seo-dashboard.data', $project))->assertOk()->json();

        $this->assertSame('empty', $sd['state']);
        $this->assertSame([], $sd['performance']);
        $this->assertSame([], $sd['daily']);
        $this->assertFalse($sd['health']['available']);
        $this->assertSame(['verify', 'crawl', 'google'], array_column($sd['next_steps'], 'key'));
        $this->assertTrue($sd['next_steps'][0]['done']);
        $this->assertNull($this->actingAs($project->owner)->getJson(route('seo-dashboard.trend', $project))->assertOk()->json('from'));
        $this->assertTrue($sd['can_manage']);
    }

    public function test_crawl_completed_queues_one_refresh_per_project_within_the_debounce_window(): void
    {
        Queue::fake();
        [$project, $crawl] = $this->reportProject();
        Queue::fake(); // ignore pushes from building the fixture

        event(new CrawlCompleted($crawl));
        event(new CrawlCompleted($crawl));

        Queue::assertPushed(RefreshDashboardSummaryJob::class, 1);
        Queue::assertPushed(RefreshDashboardSummaryJob::class, fn ($job) => $job->projectId === $project->id && $job->queue === 'default' && $job->delay !== null);
    }

    public function test_sync_snapshot_and_completed_action_trigger_a_refresh(): void
    {
        Queue::fake();
        $a = $this->createProject();
        $b = $this->createProject();
        $c = $this->createProject();
        $integration = $this->connectedIntegration($a);
        Queue::fake();
        Cache::flush(); // the fixture itself may have started the 30-second debounce window

        $run = SyncRun::query()->create(['integration_id' => $integration->id, 'project_id' => $a->id, 'type' => 'increment', 'status' => SyncRun::RUNNING]);
        Queue::assertNothingPushed(); // a running sync does not refresh
        $run->update(['status' => SyncRun::SUCCESS]);
        $this->snapshots($b, [5]);
        $action = $this->makeAction($c, ActionStatus::Executing);
        $action->forceFill(['status' => ActionStatus::Completed, 'completed_at' => now()])->save(); // status is not mass-assignable; the workflow uses forceFill too

        foreach ([$a, $b, $c] as $p) {
            Queue::assertPushed(RefreshDashboardSummaryJob::class, fn ($job) => $job->projectId === $p->id);
        }
    }

    public function test_a_failing_refresh_never_breaks_the_caller(): void
    {
        [$project, $crawl] = $this->reportProject();
        $this->mock(DashboardService::class)->shouldReceive('refresh')->andThrow(new RuntimeException('database down'));

        (new RefreshDashboardSummaryJob($project->id))->handle(app(DashboardService::class));
        event(new CrawlCompleted($crawl)); // runs the job on the sync queue

        $this->assertTrue(true, 'No exception reached the crawl.');
    }

    public function test_dispatch_errors_are_swallowed(): void
    {
        Queue::shouldReceive('connection')->andThrow(new RuntimeException('queue down'));
        Queue::shouldReceive('push')->andThrow(new RuntimeException('queue down'));

        ReportingServiceProvider::refresh(123456);
        $this->assertTrue(true);
    }

    public function test_refresh_command(): void
    {
        [$project] = $this->reportProject();
        $this->artisan('dashboard:refresh', ['project' => $project->id])->assertSuccessful();

        $this->assertSame(72, DashboardSummary::query()->where('project_id', $project->id)->sole()->value['health']['score']);
    }

    public function test_dashboard_page_shows_real_controls_for_managers_only(): void
    {
        [$project] = $this->reportProject();
        $viewer = $this->userWithRole($project, Role::Viewer);

        $owner = $this->actingAs($project->owner)->get(route('seo-dashboard.index', $project))->assertOk()->assertDontSee('Preview role')->assertDontSee('not available yet');
        $this->assertTrue($owner->viewData('sd')['can_manage']);
        $this->assertSame(route('exports.dashboard', $project), $owner->viewData('sd')['urls']['export']);
        $this->assertFalse($this->actingAs($viewer)->get(route('seo-dashboard.index', $project))->viewData('sd')['can_manage']);
    }
}
