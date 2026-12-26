<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Role;
use App\Models\AlertPreference;
use App\Models\Project;
use App\Models\Report;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Notifications\ReportReadyNotification;
use App\Services\Monitoring\AlertPreferences;
use App\Services\Reports\ReportScheduler;
use App\Services\Reports\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsGoogleData;
use Tests\Concerns\BuildsMonitoringData;
use Tests\Concerns\BuildsReportData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 12 share links (M12.6: hashed token, expiry, revoke, view-only, rate limit) and scheduled reports (fake clock, opt-in recipients, e-mailed link). */
class ReportSharingAndSchedulesTest extends TestCase
{
    use BuildsGoogleData, BuildsMonitoringData, BuildsReportData, CreatesProjects, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: Project, 1: Report} */
    private function ready(): array
    {
        [$project] = $this->reportProject();
        $id = $this->actingAs($project->owner)->postJson(route('reports.store', $project), $this->reportPayload(['sections' => ['executive_summary']]))->json('report.id');

        return [$project, Report::query()->findOrFail($id)];
    }

    private function token(string $url): string
    {
        return substr($url, strrpos($url, '/') + 1);
    }

    public function test_share_link_is_valid_view_only_and_stored_hashed(): void
    {
        [$project, $report] = $this->ready();
        $res = $this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 14])->assertOk();
        $token = $this->token($res->json('url'));
        $report->refresh();

        $this->assertSame(48, strlen($token));
        $this->assertSame(hash('sha256', $token), $report->share_token_hash);
        $this->assertStringNotContainsString($token, (string) json_encode($report->getAttributes()));
        $this->assertTrue($report->share_expires_at->between(now()->addDays(14)->subMinute(), now()->addDays(14)->addMinute()));
        $this->assertArrayNotHasKey('share_token_hash', $res->json('report'));

        auth()->logout();
        $this->get('/shared-reports/'.$token)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, $report->refresh()->share_views);
        $this->post('/shared-reports/'.$token)->assertStatus(405);
    }

    public function test_expired_revoked_and_wrong_tokens_do_not_open_the_report(): void
    {
        [$project, $report] = $this->ready();
        $token = $this->token($this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 1])->json('url'));
        auth()->logout();

        $this->get('/shared-reports/'.str_repeat('a', 48))->assertNotFound();
        $this->get('/shared-reports/'.$token.'x')->assertNotFound();
        $this->get('/shared-reports/short')->assertNotFound();

        Carbon::setTestNow(now()->addDays(2));
        $this->get('/shared-reports/'.$token)->assertNotFound();
        Carbon::setTestNow();

        $token2 = $this->token($this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 5])->json('url'));
        $this->get('/shared-reports/'.$token)->assertNotFound(); // a new link replaces the old one
        $this->actingAs($project->owner)->deleteJson(route('reports.share.revoke', [$project, $report]))->assertOk();
        auth()->logout();
        $this->get('/shared-reports/'.$token2)->assertNotFound();
    }

    public function test_share_rules(): void
    {
        [$project, $report] = $this->ready();
        $this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 0])->assertJsonValidationErrors('days');
        $this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 91])->assertJsonValidationErrors('days');
        $report->forceFill(['status' => 'failed'])->save();
        $this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 3])->assertStatus(422);
        $this->assertNull($report->refresh()->share_token_hash);
    }

    public function test_share_downloads_are_rate_limited(): void
    {
        [$project, $report] = $this->ready();
        $token = $this->token($this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 3])->json('url'));
        auth()->logout();

        for ($i = 0; $i < 30; $i++) {
            $this->get('/shared-reports/'.$token)->assertOk();
        }
        $this->get('/shared-reports/'.$token)->assertStatus(429);
    }

    public function test_schedule_creation_and_validation(): void
    {
        [$project] = $this->reportProject();
        $member = $this->userWithRole($project, Role::Viewer);
        $stranger = User::factory()->create();
        $post = fn (array $over) => $this->actingAs($project->owner)->postJson(route('reports.schedules.store', $project), $over + ['title' => 'Weekly', 'frequency' => 'weekly', 'day' => 'monday', 'time' => '06:00', 'sections' => ['traffic'], 'recipients' => [$member->id]]);

        $post(['frequency' => 'daily'])->assertJsonValidationErrors('frequency');
        $post(['day' => 'someday'])->assertJsonValidationErrors('day');
        $post(['frequency' => 'monthly', 'day' => '31'])->assertJsonValidationErrors('day');
        $post(['time' => '25:00'])->assertJsonValidationErrors('time');
        $post(['recipients' => [$stranger->id]])->assertJsonValidationErrors('recipients');
        $post(['sections' => []])->assertJsonValidationErrors('sections');
        $this->assertSame(0, ReportSchedule::query()->count());

        $post([])->assertCreated()->assertJsonPath('schedule.active', true);
        $s = ReportSchedule::query()->sole();
        $this->assertTrue($s->next_run_at->isMonday());
        $this->actingAs($project->owner)->patchJson(route('reports.schedules.update', [$project, $s]), ['active' => false])->assertOk()->assertJsonPath('schedule.next', null);
        $other = $this->createProject();
        $this->actingAs($other->owner)->deleteJson(route('reports.schedules.destroy', [$other, $s]))->assertNotFound();
        $this->actingAs($project->owner)->deleteJson(route('reports.schedules.destroy', [$project, $s]))->assertOk();
        $this->assertSame(0, ReportSchedule::query()->count());
    }

    public function test_scheduled_report_is_created_on_time_and_only_opted_in_recipients_get_the_link(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-23 10:00:00'); // Wednesday
        [$project] = $this->reportProject();
        $in = $this->userWithRole($project, Role::Viewer);
        $out = $this->userWithRole($project, Role::Editor);
        $notChosen = $this->userWithRole($project, Role::Viewer);
        $this->actingAs($in)->postJson(route('reports.subscription', $project), ['email' => true])->assertOk()->assertJsonPath('opted_in', true);
        $this->actingAs($notChosen)->postJson(route('reports.subscription', $project), ['email' => true])->assertOk();
        $this->actingAs($project->owner)->postJson(route('reports.schedules.store', $project), ['title' => 'Weekly', 'frequency' => 'weekly', 'day' => 'monday', 'time' => '06:00',
            'sections' => ['executive_summary', 'traffic'], 'recipients' => [$in->id, $out->id]])->assertCreated();

        Carbon::setTestNow('2026-12-28 05:59:00');
        $this->artisan('reports:run-scheduled')->assertSuccessful();
        $this->assertSame(0, Report::query()->count(), 'Not due yet.');

        Carbon::setTestNow('2026-12-28 06:01:00');
        $this->artisan('reports:run-scheduled')->assertSuccessful();
        $this->artisan('reports:run-scheduled')->assertSuccessful(); // a second tick does not create a duplicate
        $report = Report::query()->sole();
        $this->assertSame('ready', $report->status->value);
        $this->assertSame(['2026-12-21', '2026-12-27'], [$report->period_start->toDateString(), $report->period_end->toDateString()]);
        $this->assertNull($report->user_id);
        $this->assertSame('2027-01-04 06:00', ReportSchedule::query()->sole()->next_run_at->format('Y-m-d H:i'));

        Notification::assertSentTo($in, ReportReadyNotification::class, function (ReportReadyNotification $n) use ($in, $report) {
            $mail = $n->toMail($in);

            return $mail->actionUrl === route('reports.index', ['project' => $report->project_id, 'report' => $report->id]) && ! str_contains($mail->actionUrl, 'shared-reports');
        });
        Notification::assertNotSentTo($out, ReportReadyNotification::class);       // chosen, but did not opt in
        Notification::assertNotSentTo($notChosen, ReportReadyNotification::class); // opted in, but not chosen on this schedule
    }

    public function test_schedules_skip_unverified_projects(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        $project = $this->createProject(verified: false);
        ReportSchedule::query()->create(['project_id' => $project->id, 'title' => 'W', 'frequency' => 'weekly', 'day' => 'monday', 'time' => '06:00', 'sections' => ['traffic'], 'recipients' => [], 'active' => true, 'next_run_at' => now()->subMinute()]);

        $this->artisan('reports:run-scheduled')->assertSuccessful();
        $this->assertSame(0, Report::query()->count());
    }

    public function test_report_opt_in_lives_in_alert_preferences_without_touching_module_11_preferences(): void
    {
        [$project] = $this->reportProject();
        $user = $project->owner;
        $prefs = app(AlertPreferences::class);
        $before = $prefs->page($user, $project, Role::Owner);

        $this->actingAs($user)->postJson(route('reports.subscription', $project), ['email' => true])->assertOk();

        $this->assertTrue(ReportScheduler::optedIn($user->id, $project));
        $this->assertSame(ReportScheduler::PREFERENCE_TYPE, AlertPreference::query()->sole()->type);
        $this->assertEquals($before, $prefs->page($user, $project, Role::Owner), 'The Module 11 alert preferences page is unchanged.');
        $this->actingAs($user)->postJson(route('reports.subscription', $project), ['email' => false])->assertOk();
        $this->assertFalse(ReportScheduler::optedIn($user->id, $project));
        $this->actingAs(User::factory()->create())->postJson(route('reports.subscription', $project), ['email' => true])->assertNotFound();
    }

    public function test_a_deleted_report_has_no_working_share_link(): void
    {
        [$project, $report] = $this->ready();
        $token = $this->token($this->actingAs($project->owner)->postJson(route('reports.share', [$project, $report]), ['days' => 3])->json('url'));
        app(ReportService::class)->delete($report, $project->owner);
        auth()->logout();

        $this->get('/shared-reports/'.$token)->assertNotFound();
    }
}
