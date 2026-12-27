<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Role;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsGoogleData;
use Tests\Concerns\BuildsMonitoringData;
use Tests\Concerns\BuildsReportData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 12 exports (M12.8): streamed CSV with BOM, formula-injection protection, authorization and the 30-per-minute limit, also on the four existing exports. */
class ExportsTest extends TestCase
{
    use BuildsGoogleData, BuildsMonitoringData, BuildsReportData, CreatesProjects, RefreshDatabase;

    public function test_dashboard_export_has_headers_bom_and_the_daily_rows(): void
    {
        [$project] = $this->reportProject();
        $res = $this->actingAs($this->userWithRole($project, Role::Viewer))->get(route('exports.dashboard', [$project, 'range' => 7]))->assertOk();
        $csv = $res->streamedContent();

        $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=dashboard-', (string) $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertSame('Date,Clicks,Impressions,"CTR (%)","Average position","Organic users",Sessions', trim($lines[0]));
        $this->assertCount(8, $lines); // header + 7 days
        $this->assertStringStartsWith($this->day(7), $lines[1]);

        $this->actingAs($project->owner)->get(route('exports.dashboard', [$project, 'from' => $this->day(3), 'to' => $this->day(0)]))->assertOk(); // today is allowed for the dashboard
        $this->actingAs($project->owner)->get(route('exports.dashboard', [$project, 'from' => $this->day(1), 'to' => $this->day(5)]), ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_opportunity_and_alert_exports_escape_formulas(): void
    {
        [$project] = $this->reportProject();
        Opportunity::query()->create(['project_id' => $project->id, 'type' => 'quick_win', 'query' => '=HYPERLINK("http://evil","x")', 'url' => $project->base_url.'/', 'gain' => 12, 'score' => 80,
            'priority' => 'high', 'status' => 'open', 'evidence' => '@SUM(1)', 'action' => '+cmd', 'metrics' => [], 'subject_hash' => sha1('o')]);

        $csv = $this->actingAs($project->owner)->get(route('exports.opportunities', $project))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM(1)", $csv);
        $this->assertStringContainsString("'+cmd", $csv);

        $this->actingAs($project->owner)->get(route('exports.alerts', $project))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertSame(2, DB::table('audit_logs')->where('project_id', $project->id)->where('event', 'like', 'export.%')->count());
    }

    public function test_exports_need_membership_and_a_verified_project(): void
    {
        [$project] = $this->reportProject();
        $unverified = $this->createProject(verified: false);

        foreach (['exports.dashboard', 'exports.alerts', 'exports.opportunities'] as $name) {
            $this->actingAs(User::factory()->create())->get(route($name, $project))->assertNotFound();
            $this->actingAs($unverified->owner)->get(route($name, $unverified))->assertForbidden(); // project.verified, like the other Google and report pages
        }
        auth()->logout();
        $this->get(route('exports.alerts', $project))->assertRedirect('/login');
    }

    public function test_new_exports_are_limited_to_30_per_minute_per_user(): void
    {
        [$project] = $this->reportProject();
        $viewer = $this->userWithRole($project, Role::Viewer);
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($viewer)->get(route('exports.alerts', $project))->assertOk();
        }
        $this->actingAs($viewer)->get(route('exports.alerts', $project))->assertStatus(429);
        $this->actingAs($project->owner)->get(route('exports.alerts', $project))->assertOk(); // per user, not per project
        $this->actingAs($viewer)->get(route('seo-dashboard.index', $project))->assertOk(); // the dashboard itself is not limited
    }

    /** The four existing exports keep their response and authorization; only the 30/min limit was added. */
    public function test_existing_exports_keep_working_and_are_rate_limited(): void
    {
        [$project, $crawl] = $this->reportProject();
        $urls = [route('actions.export', $project), route('audit.export', $project), route('onpage.export', $project), route('crawls.export', [$project, $crawl])];

        foreach ($urls as $url) {
            $res = $this->actingAs($project->owner)->get($url);
            $this->assertSame(200, $res->getStatusCode(), $url);
            $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'), $url);
            $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        }

        $user = $this->userWithRole($project, Role::Viewer);
        foreach ($urls as $url) {
            for ($i = 0; $i < 30; $i++) {
                $this->assertNotSame(429, $this->actingAs($user)->get($url)->getStatusCode());
            }
            $this->actingAs($user)->get($url)->assertStatus(429);
            $this->travel(61)->seconds();
        }
    }
}
