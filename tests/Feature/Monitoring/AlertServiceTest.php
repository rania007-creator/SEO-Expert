<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Enums\AlertSeverity as Sev;
use App\Enums\AlertType;
use App\Enums\Role;
use App\Models\Alert;
use App\Models\AlertPreference;
use App\Models\AuditLog;
use App\Models\Project;
use App\Notifications\AlertDigestNotification;
use App\Notifications\AlertMailNotification;
use App\Notifications\AlertNotification;
use App\Services\Monitoring\AlertService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Guide M11.7: grouping by fingerprint, occurrences, flapping, auto-resolve, storm cap, lifecycle, notifications and preferences. */
class AlertServiceTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function raise(Project $p, string $seed = 'a', ?string $occurrence = null, Sev $sev = Sev::Warning, AlertType $type = AlertType::ExecutionFailed): Alert
    {
        return app(AlertService::class)->raise($p, $type, $sev, 'Title '.$seed, 'Message', ['x' => 1], $seed, $occurrence);
    }

    public function test_one_cause_is_one_alert_and_occurrences_count_new_events_only(): void
    {
        $p = $this->createProject();
        $a = $this->raise($p, 'action:1', '1');
        $this->raise($p, 'action:1', '1');   // same condition evaluated again
        $this->raise($p, 'action:1', '2');   // a new occurrence of the same cause
        $b = $this->raise($p, 'action:2', '1');

        $this->assertSame(2, Alert::query()->count());
        $this->assertSame(2, $a->fresh()->occurrences);
        $this->assertNotSame($a->id, $b->id);
    }

    public function test_severity_only_goes_up_while_open(): void
    {
        $p = $this->createProject();
        $a = $this->raise($p, 's', null, Sev::Warning);
        $this->raise($p, 's', null, Sev::Critical);
        $this->raise($p, 's', null, Sev::Info);
        $this->assertSame(Sev::Critical, $a->fresh()->severity);
    }

    public function test_auto_resolve_and_flapping_reopens_the_same_alert(): void
    {
        $p = $this->createProject();
        $svc = app(AlertService::class);
        $a = $this->raise($p, 'x');
        $this->raise($p, 'y');
        $this->assertSame(1, $svc->resolveMissing($p, AlertType::ExecutionFailed, ['y']));
        $this->assertSame('resolved', $a->fresh()->status);
        $this->assertTrue($a->fresh()->auto_resolved);

        $again = $this->raise($p, 'x');   // back within the grouping window: same row, open again
        $this->assertSame($a->id, $again->id);
        $this->assertSame('open', $again->fresh()->status);

        Carbon::setTestNow(now()->addHours(3));
        $svc->resolveMissing($p, AlertType::ExecutionFailed, []);
        Carbon::setTestNow(now()->addHours(3));
        $later = $this->raise($p, 'x');   // long after: a new alert
        $this->assertNotSame($a->id, $later->id);
        Carbon::setTestNow();
    }

    public function test_storm_cap_folds_new_causes_into_an_open_alert(): void
    {
        config(['seo.alerts.storm_cap_per_hour' => 3]);
        $p = $this->createProject();
        Notification::fake();
        foreach (range(1, 8) as $i) {
            $this->raise($p, 'cause:'.$i);
        }
        $this->assertSame(3, Alert::query()->where('project_id', $p->id)->count());
        $this->assertSame(5, (int) Alert::query()->latest('id')->first()->data['folded']);
        Notification::assertSentTimes(AlertNotification::class, 3);   // folded causes notify nobody
    }

    public function test_acknowledge_and_resolve_are_audited(): void
    {
        $p = $this->createProject();
        $a = $this->raise($p);
        app(AlertService::class)->acknowledge($a, $p->owner);
        $this->assertSame('acknowledged', $a->fresh()->status);
        app(AlertService::class)->resolve($a->fresh(), $p->owner);
        $this->assertSame('resolved', $a->fresh()->status);
        $this->assertFalse($a->fresh()->auto_resolved);
        $this->assertSame(1, AuditLog::query()->where('event', 'alert.acknowledged')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'alert.resolved')->count());
    }

    public function test_members_are_notified_in_app_and_critical_alerts_are_mailed_to_owner_and_manager_only(): void
    {
        Notification::fake();
        $p = $this->createProject();
        $manager = $this->userWithRole($p, Role::SeoManager);
        $editor = $this->userWithRole($p, Role::Editor);
        $outsider = $this->createProject()->owner;

        $this->raise($p, 'w', null, Sev::Warning);
        Notification::assertSentTo([$p->owner, $manager, $editor], AlertNotification::class);
        Notification::assertNotSentTo($outsider, AlertNotification::class);
        Notification::assertNotSentTo($p->owner, AlertMailNotification::class);

        $this->raise($p, 'c', null, Sev::Critical);
        Notification::assertSentTo([$p->owner, $manager], AlertMailNotification::class);
        Notification::assertNotSentTo($editor, AlertMailNotification::class);
    }

    public function test_preferences_and_digest_are_respected(): void
    {
        Notification::fake();
        $p = $this->createProject();
        $editor = $this->userWithRole($p, Role::Editor);
        AlertPreference::query()->create(['user_id' => $p->owner->id, 'project_id' => $p->id, 'type' => AlertType::ExecutionFailed->value, 'in_app_enabled' => false, 'email_enabled' => false]);
        AlertPreference::query()->create(['user_id' => $editor->id, 'project_id' => $p->id, 'type' => AlertType::ExecutionFailed->value, 'in_app_enabled' => true, 'email_enabled' => true]);
        $this->raise($p, 'c', null, Sev::Critical);
        Notification::assertNotSentTo($p->owner, AlertNotification::class);
        Notification::assertNotSentTo($p->owner, AlertMailNotification::class);
        Notification::assertSentTo($editor, AlertMailNotification::class);

        AlertPreference::query()->create(['user_id' => $editor->id, 'project_id' => $p->id, 'type' => '*', 'digest' => true]);
        $this->raise($p, 'd', null, Sev::Critical);
        Notification::assertSentToTimes($editor, AlertMailNotification::class, 1);   // the digest replaces single e-mails

        $this->artisan('alerts:send-digests')->assertSuccessful();
        Notification::assertSentTo($editor, AlertDigestNotification::class);
    }

    public function test_the_alert_email_is_queued_and_contains_no_evidence(): void
    {
        $p = $this->createProject();
        $a = app(AlertService::class)->raise($p, AlertType::Errors404Spike, Sev::Critical, 'Pages broke', 'Two pages answer 404.',
            ['pages' => [['url' => 'https://secret-page.example/x']], 'token' => 'should-not-leak'], 'pages');
        $n = new AlertMailNotification($a);
        $this->assertInstanceOf(ShouldQueue::class, $n);
        $mail = $n->toMail($p->owner);
        $text = implode(' ', array_merge($mail->introLines, $mail->outroLines)).' '.$mail->subject.' '.$mail->actionUrl;
        $this->assertStringContainsString('Pages broke', $text);
        $this->assertStringContainsString('/alerts', (string) $mail->actionUrl);
        $this->assertStringNotContainsString('secret-page', $text);
        $this->assertStringNotContainsString('should-not-leak', $text);
    }
}
