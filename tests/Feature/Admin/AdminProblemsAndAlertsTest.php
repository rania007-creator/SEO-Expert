<?php

namespace Tests\Feature\Admin;

use App\Enums\PlatformAlertType;
use App\Enums\PlatformProblemStatus;
use App\Enums\PlatformProblemType;
use App\Models\AuditLog;
use App\Models\PlatformAlert;
use App\Models\PlatformAlertPreference;
use App\Models\PlatformProblem;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Services\Admin\PlatformAlertService;
use App\Services\Admin\PlatformProblemService;
use App\Services\Admin\SettingsRepository;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** A1.12 / A1.13 / FR-51 / FR-52 / TC-34. */
class AdminProblemsAndAlertsTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function problems(): PlatformProblemService
    {
        return app(PlatformProblemService::class);
    }

    private function failedJobRow(string $queue = 'crawl', string $name = 'App\\Jobs\\Crawler\\RunCrawlJob'): string
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'sync', 'queue' => $queue, 'payload' => json_encode(['displayName' => $name, 'job' => 'x', 'data' => []]), 'exception' => 'boom', 'failed_at' => now()]);

        return $uuid;
    }

    public function test_same_failure_twice_creates_one_problem_with_two_occurrences(): void
    {
        $this->problems()->record(PlatformProblemType::FailedJob, 'Job X failed', 'fp-1', ['queue' => 'crawl']);
        $this->problems()->record(PlatformProblemType::FailedJob, 'Job X failed', 'fp-1', ['queue' => 'crawl']);

        $this->assertSame(1, PlatformProblem::count());
        $this->assertSame(2, PlatformProblem::first()->occurrences);
    }

    public function test_a_failed_job_event_creates_a_problem_and_redacts_secrets(): void
    {
        $job = \Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\Crawler\\RunCrawlJob');
        $job->shouldReceive('getQueue')->andReturn('crawl');
        $job->shouldReceive('uuid')->andReturn('abc-uuid');
        $event = new JobFailed('database', $job, new \RuntimeException('SQLSTATE password=hunter2 token: abcdefghijklmnopqrstuvwxyz0123456789ABCD api_key=sk-secret'));

        event($event);
        event($event);

        $problem = PlatformProblem::sole();
        $this->assertSame(2, $problem->occurrences);
        $this->assertSame('abc-uuid', $problem->source_ref);
        $blob = json_encode($problem->details);
        foreach (['hunter2', 'abcdefghijklmnopqrstuvwxyz0123456789ABCD', 'sk-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $blob);
        }
    }

    public function test_repeated_error_threshold_creates_one_repeated_problem(): void
    {
        config(['seo.admin.repeated_error_threshold' => 3]);
        Cache::flush();
        for ($i = 0; $i < 4; $i++) {
            $this->problems()->record(PlatformProblemType::FailedJob, 'Flaky', 'fp-r', []);
        }
        $this->assertSame(1, PlatformProblem::where('type', 'repeated_error')->count());
        $this->assertSame(1, PlatformProblem::where('type', 'failed_job')->count());
    }

    public function test_status_transitions_valid_and_invalid(): void
    {
        $admin = $this->superAdmin();
        $p = PlatformProblem::factory()->create();

        $this->problems()->transition($p, PlatformProblemStatus::Waiting, $admin);
        $this->problems()->transition($p, PlatformProblemStatus::Open, $admin);
        $this->problems()->transition($p, PlatformProblemStatus::Resolved, $admin, 'fixed upstream');
        $this->assertSame('fixed upstream', $p->fresh()->resolution_note);
        $this->assertSame(1, AuditLog::where('event', 'platform_problem.waiting')->count());
        $this->assertSame(1, AuditLog::where('event', 'platform_problem.resolved')->count());

        $this->expectException(\DomainException::class);
        $this->problems()->transition($p->fresh(), PlatformProblemStatus::Open, $admin);
    }

    public function test_a_recurrence_after_resolution_creates_a_new_row(): void
    {
        $admin = $this->superAdmin();
        $p = $this->problems()->record(PlatformProblemType::FailedJob, 'T', 'fp-9', []);
        $this->problems()->transition($p, PlatformProblemStatus::Resolved, $admin);
        $this->problems()->record(PlatformProblemType::FailedJob, 'T', 'fp-9', []);

        $this->assertSame(2, PlatformProblem::count());
    }

    public function test_retry_restarts_an_allow_listed_job_and_it_leaves_the_failed_list(): void
    {
        Queue::fake();
        $uuid = $this->failedJobRow('crawl');
        $p = PlatformProblem::factory()->create(['source_ref' => $uuid]);

        $this->actingAs($this->superAdmin())->post("/admin/problems/{$p->id}/action", ['action' => 'retry_failed_job'])->assertSessionHas('success');

        $this->assertSame(0, DB::table('failed_jobs')->where('uuid', $uuid)->count());
        $this->assertSame(PlatformProblemStatus::Open, $p->fresh()->status, 'stays open until the administrator resolves it');
        $this->assertSame(1, AuditLog::where('event', 'platform_problem.action_taken')->where('meta->result', 'ok')->count());
    }

    public function test_execution_queue_jobs_are_never_restarted_here(): void
    {
        Queue::fake();
        $a = $this->failedJobRow('execution', 'App\\Jobs\\SomeJob');
        $b = $this->failedJobRow('default', 'App\\Jobs\\ExecuteActionJob');
        $this->actingAs($this->superAdmin());

        foreach ([$a, $b] as $uuid) {
            $p = PlatformProblem::factory()->create(['source_ref' => $uuid]);
            $this->post("/admin/problems/{$p->id}/action", ['action' => 'retry_failed_job'])->assertSessionHas('error');
            $this->assertSame(PlatformProblemStatus::Open, $p->fresh()->status);
            $this->assertNotNull($p->fresh()->last_action_error);
            $this->assertSame(1, DB::table('failed_jobs')->where('uuid', $uuid)->count());
        }
        Queue::assertNothingPushed();
        $this->assertSame(2, AuditLog::where('event', 'platform_problem.action_taken')->where('meta->result', 'failed')->count());
    }

    public function test_failing_action_keeps_the_problem_open_and_shows_the_error(): void
    {
        $p = PlatformProblem::factory()->create(['source_ref' => 'missing-uuid']);

        $this->actingAs($this->superAdmin())->post("/admin/problems/{$p->id}/action", ['action' => 'retry_failed_job'])->assertSessionHas('error');
        $this->get("/admin/problems/{$p->id}")->assertSee('no longer in the failed jobs list');
        $this->assertSame(PlatformProblemStatus::Open, $p->fresh()->status);
    }

    public function test_unlock_account_clears_the_login_limiter(): void
    {
        $user = User::factory()->create(['email' => 'locked@example.com']);
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => 'locked@example.com', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'locked@example.com', 'password' => 'password'])->assertStatus(429);

        $problem = PlatformProblem::where('type', 'locked_account')->sole();
        $this->assertSame($user->id, $problem->user_id);

        $this->actingAs($this->superAdmin())->post("/admin/problems/{$problem->id}/action", ['action' => 'unlock_account'])->assertSessionHas('success');
        auth()->logout();
        $this->post('/login', ['email' => 'locked@example.com', 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_actions_are_type_checked_and_resolved_is_final(): void
    {
        $this->actingAs($this->superAdmin());
        $p = PlatformProblem::factory()->ofType(PlatformProblemType::ExpiredIntegration)->create();
        $this->post("/admin/problems/{$p->id}/action", ['action' => 'retry_failed_job'])->assertSessionHas('error');
        $this->post("/admin/problems/{$p->id}/action", ['action' => 'drop_database'])->assertSessionHasErrors('action');

        $this->post("/admin/problems/{$p->id}/action", ['action' => 'mark_resolved', 'note' => 'ok'])->assertSessionHas('success');
        $this->post("/admin/problems/{$p->id}/action", ['action' => 'mark_waiting'])->assertSessionHas('error');
        $this->assertSame(PlatformProblemStatus::Resolved, $p->fresh()->status);
    }

    public function test_list_filters_and_details_escape_content(): void
    {
        $bad = PlatformProblem::factory()->create(['title' => '<script>x</script>', 'details' => ['message' => '<b>bad</b>']]);
        PlatformProblem::factory()->ofType(PlatformProblemType::LockedAccount)->create(['title' => 'Locked one']);
        $this->actingAs($this->superAdmin());

        $this->get('/admin/problems?type=locked_account')->assertSee('Locked one');
        $this->get('/admin/problems')->assertDontSee('<script>x</script>', false);
        $this->get("/admin/problems/{$bad->id}")->assertDontSee('<b>bad</b>', false);
        $this->get('/admin/problems?type=nope&status=nope')->assertOk();
    }

    public function test_empty_problem_list_shows_an_empty_state(): void
    {
        $this->actingAs($this->superAdmin())->get('/admin/problems')->assertSee('No problems');
    }

    public function test_alert_is_stored_in_app_and_emailed_to_verified_active_super_admins(): void
    {
        Notification::fake();
        $admin = $this->superAdmin();
        $unverified = $this->superAdmin();
        $unverified->forceFill(['email_verified_at' => null])->save();
        $suspended = $this->superAdmin();
        $suspended->forceFill(['suspended_at' => now()])->save();

        $alert = app(PlatformAlertService::class)->raise(PlatformAlertType::JobFailed, 'Job failed', 'A platform problem needs attention.', ['problem_id' => 1], 'seed');

        $this->assertSame('open', $alert->status);
        Notification::assertSentTo($admin, PlatformAlertNotification::class);
        Notification::assertNotSentTo([$unverified, $suspended], PlatformAlertNotification::class);
        $this->actingAs($admin)->get('/admin/alerts')->assertSee('Job failed');
    }

    public function test_email_content_has_only_type_time_message_and_link_and_uses_the_default_queue(): void
    {
        $admin = $this->superAdmin();
        $alert = PlatformAlert::factory()->create(['message' => 'Short message.', 'data' => ['token' => 'SECRET-TOKEN']]);
        $notification = new PlatformAlertNotification($alert);
        $mail = $notification->toMail($admin);
        $text = implode("\n", array_merge($mail->introLines, [$mail->actionUrl, $mail->subject]));

        $this->assertStringContainsString('Short message.', $text);
        $this->assertStringContainsString('/admin/alerts', $text);
        $this->assertStringNotContainsString('SECRET-TOKEN', $text);
        $this->assertSame('default', $notification->queue);
        $this->assertSame(3, $notification->tries);
        $this->assertSame([60, 300, 900], $notification->backoff());
    }

    public function test_email_disabled_per_type_or_globally_keeps_only_the_in_app_alert(): void
    {
        Notification::fake();
        $admin = $this->superAdmin();
        PlatformAlertPreference::create(['user_id' => $admin->id, 'type' => 'job_failed', 'email_enabled' => false, 'in_app_enabled' => true]);

        app(PlatformAlertService::class)->raise(PlatformAlertType::JobFailed, 'T', 'm', [], 'a');
        Notification::assertNothingSent();
        $this->assertSame(1, PlatformAlert::count());

        PlatformAlertPreference::where('user_id', $admin->id)->update(['email_enabled' => true]);
        app(SettingsRepository::class)->set('alerts.email_enabled', '0');
        app(PlatformAlertService::class)->raise(PlatformAlertType::JobFailed, 'T2', 'm', [], 'b');
        Notification::assertNothingSent();
        $this->assertSame(2, PlatformAlert::count());
    }

    public function test_grouping_window_counts_repeats_and_storm_cap_folds_new_alerts(): void
    {
        Notification::fake();
        $this->superAdmin();
        $svc = app(PlatformAlertService::class);

        $svc->raise(PlatformAlertType::JobFailed, 'Same', 'm', [], 'same');
        $svc->raise(PlatformAlertType::JobFailed, 'Same', 'm', [], 'same');
        $this->assertSame(1, PlatformAlert::count());
        $this->assertSame(2, PlatformAlert::first()->occurrences);
        Notification::assertSentTimes(PlatformAlertNotification::class, 1);

        config(['seo.admin.alert_storm_cap_per_hour' => 3]);
        for ($i = 0; $i < 10; $i++) {
            $svc->raise(PlatformAlertType::JobFailed, "T$i", 'm', [], "x$i");
        }
        $this->assertLessThanOrEqual(3, PlatformAlert::count());
    }

    public function test_acknowledge_resolve_and_preferences_are_audited_and_saved(): void
    {
        $admin = $this->superAdmin();
        $alert = PlatformAlert::factory()->create();
        $this->actingAs($admin);

        $this->post("/admin/alerts/{$alert->id}/acknowledge")->assertRedirect();
        $this->assertSame('acknowledged', $alert->fresh()->status);
        $this->post("/admin/alerts/{$alert->id}/resolve")->assertRedirect();
        $this->assertSame('resolved', $alert->fresh()->status);
        $this->assertSame(1, AuditLog::where('event', 'platform_alert.acknowledged')->count());
        $this->assertSame(1, AuditLog::where('event', 'platform_alert.resolved')->count());

        $this->patch('/admin/alerts/preferences', ['prefs' => ['job_failed' => ['in_app' => 1], 'security_event' => ['email' => 1, 'in_app' => 1]]])->assertRedirect();
        $this->assertFalse((bool) PlatformAlertPreference::where('user_id', $admin->id)->where('type', 'job_failed')->value('email_enabled'));
        $this->assertTrue((bool) PlatformAlertPreference::where('user_id', $admin->id)->where('type', 'security_event')->value('email_enabled'));
        $this->assertFalse((bool) PlatformAlertPreference::where('user_id', $admin->id)->where('type', 'integration_error')->value('in_app_enabled'));
    }

    public function test_alert_types_disabled_in_app_are_hidden_from_that_admin_and_the_bell(): void
    {
        $admin = $this->superAdmin();
        PlatformAlert::factory()->ofType(PlatformAlertType::SecurityEvent)->create(['title' => 'Hidden security alert']);
        PlatformAlertPreference::create(['user_id' => $admin->id, 'type' => 'security_event', 'email_enabled' => true, 'in_app_enabled' => false]);

        $this->actingAs($admin)->get('/admin/alerts')->assertDontSee('Hidden security alert');
        app(PlatformAlertService::class)->raise(PlatformAlertType::SecurityEvent, 'Raised security alert', 'm', [], 'seed-x');
        $this->assertSame(0, $admin->notifications()->count(), 'a type switched off in the application does not reach the bell');
    }

    public function test_new_problem_raises_the_matching_platform_alert(): void
    {
        Notification::fake();
        $this->superAdmin();
        $this->problems()->recordExpiredIntegration(5, 'google', 'revoked');

        $alert = PlatformAlert::sole();
        $this->assertSame(PlatformAlertType::IntegrationError, $alert->type);
        Notification::assertSentTimes(PlatformAlertNotification::class, 1);
    }

    public function test_secrets_in_error_text_never_reach_the_problem_screens(): void
    {
        $p = $this->problems()->record(PlatformProblemType::FailedJob, 'Token problem', 'fp-s', ['message' => $this->problems()->redact('Authorization: Bearer abc123 password=hunter2')]);
        $this->actingAs($this->superAdmin());
        $this->get("/admin/problems/{$p->id}")->assertDontSee('hunter2');
    }

    public function test_alert_mail_failure_does_not_create_a_feedback_loop(): void
    {
        $job = \Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('Illuminate\\Notifications\\SendQueuedNotifications');
        event(new JobFailed('database', $job, new \RuntimeException('smtp down')));

        $this->assertSame(0, PlatformProblem::count());
    }
}
