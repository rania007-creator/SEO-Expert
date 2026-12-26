<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Models\Report;
use App\Services\Dashboard\DashboardService;
use App\Services\Reports\ReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsGoogleData;
use Tests\Concerns\BuildsMonitoringData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/**
 * Module 12 performance benchmark (guide M12 testing): 5,000 crawled pages and 100,000 Search Console rows, dashboard under 3 seconds.
 * Opt-in, because it inserts about 105,000 rows: SEO_PERF_TESTS=1 php artisan test --filter=DashboardPerformanceTest. Timings are printed and
 * recorded in docs/module-reports/module-12.md.
 */
class DashboardPerformanceTest extends TestCase
{
    use BuildsGoogleData, BuildsMonitoringData, CreatesProjects, RefreshDatabase;

    public function test_dashboard_and_report_with_5000_pages_and_100k_search_rows(): void
    {
        if (getenv('SEO_PERF_TESTS') !== '1') {
            $this->markTestSkipped('Opt-in benchmark: set SEO_PERF_TESTS=1.');
        }
        Storage::fake('local');
        $project = $this->createProject();
        $crawl = $this->analysedCrawl($project, 70);
        $crawl->forceFill(['pages_crawled' => 5000])->save();
        $now = now()->toDateTimeString();

        foreach (array_chunk(range(1, 5000), 1000) as $chunk) {
            DB::table('pages')->insert(array_map(fn ($i) => ['crawl_id' => $crawl->id, 'project_id' => $project->id, 'url' => $project->base_url.'/p/'.$i, 'url_hash' => sha1('p'.$i),
                'normalized_url' => $project->base_url.'/p/'.$i, 'status_code' => $i % 50 === 0 ? 404 : 200, 'depth' => 1, 'created_at' => $now, 'updated_at' => $now], $chunk));
            DB::table('issues')->insert(array_map(fn ($i) => ['crawl_id' => $crawl->id, 'project_id' => $project->id, 'rule_code' => ['TITLE_MISSING', 'SITEMAP_MISSING', 'META_DESCRIPTION_MISSING'][$i % 3],
                'group' => ['on_page', 'technical', 'on_page'][$i % 3], 'severity' => ['critical', 'high', 'low'][$i % 3], 'status' => 'open', 'fingerprint' => sha1('i'.$i), 'evidence' => '{}', 'created_at' => $now, 'updated_at' => $now], $chunk));
        }
        // 100,000 rows: 200 days × 500 query/page pairs.
        for ($d = 1; $d <= 200; $d++) {
            $date = $this->day($d);
            DB::table('search_metrics')->insert(array_map(function ($q) use ($project, $date, $now) {
                $query = 'keyword '.$q;
                $page = $project->base_url.'/p/'.($q % 5000 + 1);

                return ['project_id' => $project->id, 'date' => $date, 'query' => $query, 'query_hash' => sha1($query), 'page_url' => $page, 'page_hash' => sha1($page), 'country' => 'USA',
                    'device' => 'mobile', 'search_appearance' => '', 'clicks' => $q % 7, 'impressions' => 50 + $q % 90, 'ctr' => 0.05, 'position' => 3 + $q % 40, 'created_at' => $now, 'updated_at' => $now];
            }, range(1, 500)));
        }
        $this->assertSame(100000, DB::table('search_metrics')->where('project_id', $project->id)->count());
        $dashboard = app(DashboardService::class);

        $parts = [];
        $through = $dashboard->dataThrough($project);
        $time = function (string $name, callable $fn) use (&$parts) {
            $t = microtime(true);
            $fn();
            $parts[] = sprintf('%s %.2f', $name, microtime(true) - $t);
        };
        foreach ([7, 28, 90] as $days) {
            $time('performance'.$days, fn () => $dashboard->performance($project, $through->subDays($days - 1)->toDateString(), $through->toDateString(), false));
        }
        $time('daily180', fn () => $dashboard->daily($project, $through->subDays(179), $through));
        $time('health', fn () => $dashboard->health($project, $crawl));
        $time('issues', fn () => $dashboard->issues($project, $crawl));
        $time('keywords', fn () => $dashboard->keywords($project));
        $time('activity', fn () => $dashboard->activity($project));
        $time('tiles', fn () => $dashboard->tiles($project, $crawl));

        $t = microtime(true);
        $dashboard->refresh($project);
        $compute = microtime(true) - $t;
        fwrite(STDERR, "\n  parts: ".implode(', ', $parts));

        $t = microtime(true);
        $this->actingAs($project->owner)->get(route('seo-dashboard.index', $project))->assertOk();
        $page = microtime(true) - $t;

        $t = microtime(true);
        $this->actingAs($project->owner)->getJson(route('seo-dashboard.trend', [$project, 'from' => $this->day(90), 'to' => $this->day(1)]))->assertOk();
        $trendCold = microtime(true) - $t;
        $t = microtime(true);
        $this->actingAs($project->owner)->getJson(route('seo-dashboard.trend', [$project, 'from' => $this->day(90), 'to' => $this->day(1)]))->assertOk();
        $trendWarm = microtime(true) - $t;

        $report = Report::query()->create(['project_id' => $project->id, 'title' => 'Bench', 'period_start' => $this->day(28), 'period_end' => $this->day(1), 'status' => 'queued', 'sections' => ReportBuilder::keys()]);
        $t = microtime(true);
        app(ReportBuilder::class)->build($report);
        $build = microtime(true) - $t;

        $t = microtime(true);
        $id = $this->actingAs($project->owner)->postJson(route('reports.store', $project), ['title' => 'Bench PDF', 'period_start' => $this->day(28), 'period_end' => $this->day(1), 'sections' => ReportBuilder::keys()])->json('report.id');
        $pdf = microtime(true) - $t;
        $this->assertSame('ready', Report::query()->findOrFail($id)->status->value);

        fwrite(STDERR, sprintf("\nM12 BENCHMARK (5,000 pages, 100,000 search rows)\n  dashboard full recompute: %.2f s\n  dashboard page (stored summary): %.2f s\n  trend 90 days cold: %.2f s, warm (cached): %.3f s\n  report data, 11 sections: %.2f s\n  report request incl. PDF render (sync queue): %.2f s\n", $compute, $page, $trendCold, $trendWarm, $build, $pdf));
        $this->assertLessThan(3.0, $page, 'Opening the dashboard stays under 3 seconds.');
        $this->assertLessThan(3.0, $compute, 'A full recompute stays under 3 seconds.');
    }
}
