<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Models\Project;
use App\Models\Report;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Services\Reports\ReportBranding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 12 authorization matrix: every project-scoped Module 12 route, role by role (listed in AuthorizationMatrixTest through ROUTE_NAMES). */
class ReportsHttpTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    /** Project routes of Module 12 besides seo-dashboard.index and reports.index (those two are rows of AuthorizationMatrixTest itself). */
    public const ROUTE_NAMES = ['seo-dashboard.data', 'seo-dashboard.trend', 'seo-dashboard.refresh', 'reports.data', 'reports.store', 'reports.subscription', 'reports.download',
        'reports.regenerate', 'reports.destroy', 'reports.share', 'reports.share.revoke', 'reports.schedules.store', 'reports.schedules.update', 'reports.schedules.destroy',
        'reports.branding.update', 'reports.branding.logo', 'reports.branding.logo.store', 'reports.branding.logo.destroy', 'exports.dashboard', 'exports.alerts', 'exports.opportunities'];

    /** @return array<string, array{string}> */
    public static function actors(): array
    {
        return ['owner' => ['owner'], 'seo_manager' => ['seo_manager'], 'editor' => ['editor'], 'viewer' => ['viewer'], 'non_member' => ['non_member'], 'guest' => ['guest']];
    }

    #[DataProvider('actors')]
    public function test_every_module_12_route_per_actor(string $actor): void
    {
        Storage::fake('local');
        $project = $this->createProject();
        $report = Report::query()->create(['project_id' => $project->id, 'title' => 'R', 'period_start' => now()->subDays(8)->toDateString(), 'period_end' => now()->subDay()->toDateString(),
            'status' => ReportStatus::Ready, 'sections' => ['executive_summary'], 'file_path' => 'reports/'.$project->id.'/r.pdf', 'file_size' => 4]);
        Storage::disk('local')->put('reports/'.$project->id.'/r.pdf', '%PDF');
        $schedule = ReportSchedule::query()->create(['project_id' => $project->id, 'title' => 'S', 'frequency' => 'weekly', 'day' => 'monday', 'time' => '06:00', 'sections' => ['traffic'], 'recipients' => [], 'active' => true]);
        Storage::disk('local')->put('report-logos/'.$project->id.'/logo.png', 'png');
        $project->forceFill(['settings' => array_merge((array) $project->settings, [ReportBranding::KEY => ['logo_path' => 'report-logos/'.$project->id.'/logo.png']])])->save();

        $user = match ($actor) {
            'owner' => $project->owner,
            'seo_manager' => $this->userWithRole($project, Role::SeoManager),
            'editor' => $this->userWithRole($project, Role::Editor),
            'viewer' => $this->userWithRole($project, Role::Viewer),
            'non_member' => User::factory()->create(),
            'guest' => null,
        };
        $manager = in_array($actor, ['owner', 'seo_manager'], true);
        $member = $manager || in_array($actor, ['editor', 'viewer'], true);
        $p = $project->id;

        // [route, parameters, method, body, who may] — destructive routes last.
        $rows = [
            ['seo-dashboard.data', [$p], 'GET', [], 'member'], ['seo-dashboard.trend', [$p], 'GET', [], 'member'], ['seo-dashboard.refresh', [$p], 'POST', [], 'member'],
            ['reports.data', [$p], 'GET', [], 'member'], ['reports.download', [$p, $report->id], 'GET', [], 'member'], ['reports.branding.logo', [$p], 'GET', [], 'member'],
            ['reports.subscription', [$p], 'POST', ['email' => true], 'member'],
            ['exports.dashboard', [$p], 'GET', [], 'member'], ['exports.alerts', [$p], 'GET', [], 'member'], ['exports.opportunities', [$p], 'GET', [], 'member'],
            ['reports.store', [$p], 'POST', [], 'manager'], ['reports.share', [$p, $report->id], 'POST', ['days' => 3], 'manager'], ['reports.share.revoke', [$p, $report->id], 'DELETE', [], 'manager'],
            ['reports.schedules.store', [$p], 'POST', [], 'manager'], ['reports.schedules.update', [$p, $schedule->id], 'PATCH', ['active' => false], 'manager'],
            ['reports.branding.update', [$p], 'POST', ['title' => 'T', 'accent' => 'action'], 'manager'],
            ['reports.branding.logo.store', [$p], 'POST', ['logo' => UploadedFile::fake()->createWithContent('x.php', 'x')], 'manager'],
            ['reports.regenerate', [$p, $report->id], 'POST', [], 'manager'], ['reports.branding.logo.destroy', [$p], 'DELETE', [], 'manager'],
            ['reports.schedules.destroy', [$p, $schedule->id], 'DELETE', [], 'manager'], ['reports.destroy', [$p, $report->id], 'DELETE', [], 'manager'],
        ];
        $this->assertEqualsCanonicalizing(self::ROUTE_NAMES, array_column($rows, 0));

        foreach ($rows as [$name, $params, $method, $body, $who]) {
            if ($user !== null) {
                $this->actingAs($user);
            }
            $status = $this->call($method, route($name, $params), $body, [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
            $allowed = $who === 'member' ? $member : $manager;
            $label = "$actor $method $name";
            match (true) {
                $actor === 'guest' => $this->assertSame(401, $status, $label),
                $actor === 'non_member' => $this->assertSame(404, $status, $label),
                $allowed => $this->assertContains($status, [200, 201, 422], $label),
                default => $this->assertSame(403, $status, $label),
            };
            auth()->logout();
        }
    }

    public function test_a_foreign_report_or_schedule_is_not_found(): void
    {
        $a = $this->createProject();
        $b = $this->createProject();
        $report = Report::query()->create(['project_id' => $b->id, 'title' => 'R', 'period_start' => now()->subDays(8)->toDateString(), 'period_end' => now()->subDay()->toDateString(), 'status' => ReportStatus::Failed, 'sections' => ['traffic']]);
        $schedule = ReportSchedule::query()->create(['project_id' => $b->id, 'title' => 'S', 'frequency' => 'weekly', 'day' => 'monday', 'time' => '06:00', 'sections' => ['traffic'], 'recipients' => [], 'active' => true]);

        $this->actingAs($a->owner)->postJson(route('reports.regenerate', [$a, $report]))->assertNotFound();
        $this->actingAs($a->owner)->deleteJson(route('reports.destroy', [$a, $report]))->assertNotFound();
        $this->actingAs($a->owner)->patchJson(route('reports.schedules.update', [$a, $schedule]), ['active' => false])->assertNotFound();
        $this->assertNotNull(Report::query()->find($report->id));
        $this->assertTrue($schedule->refresh()->active);
    }

    public function test_unverified_projects_are_blocked(): void
    {
        $project = $this->createProject(verified: false);

        $this->actingAs($project->owner)->get(route('seo-dashboard.index', $project))->assertForbidden();
        $this->actingAs($project->owner)->get(route('reports.index', $project))->assertForbidden();
        $this->actingAs($project->owner)->postJson(route('reports.store', $project), [])->assertForbidden();
    }
}
