<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Enums\ActionStatus as S;
use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\Role;
use App\Models\Alert;
use App\Models\AlertPreference;
use App\Models\Project;
use App\Services\Actions\ActionWorkflow;
use App\Services\Monitoring\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\BuildsGoogleData;
use Tests\Concerns\BuildsMonitoringData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Guide M11.9 over HTTP: monitoring page, alerts center, preferences, notifications, impact; roles and project isolation. */
class MonitoringHttpTest extends TestCase
{
    use BuildsActions, BuildsGoogleData, BuildsMonitoringData, CreatesProjects, RefreshDatabase;

    /** Every Module 11 project route (the authorization matrix test requires each one to be covered here). */
    public const ROUTE_NAMES = ['monitoring.index', 'alerts.index', 'alerts.preferences', 'alerts.preferences.save', 'alerts.acknowledge', 'alerts.resolve', 'actions.recheck', 'actions.impact'];

    private function alert(Project $p, string $title = 'Pages broke'): Alert
    {
        return app(AlertService::class)->raise($p, AlertType::Errors404Spike, AlertSeverity::Critical, $title, 'Two pages answer 404.', ['pages' => [['url' => 'https://'.$p->domain.'/a', 'clicks' => 3]]], 'pages');
    }

    public function test_every_member_sees_monitoring_and_alerts_outsiders_do_not(): void
    {
        $p = $this->createProject();
        $this->snapshots($p, array_fill(0, 30, 100));
        $this->alert($p);
        foreach ([Role::Viewer, Role::Editor, Role::SeoManager] as $role) {
            $u = $this->userWithRole($p, $role);
            $this->actingAs($u)->get("/projects/{$p->id}/monitoring")->assertOk()->assertSee('Search Console: clicks and impressions')->assertSee('Pages broke');
            $this->actingAs($u)->get("/projects/{$p->id}/alerts")->assertOk()->assertSee('Pages broke');
        }
        $this->actingAs($p->owner)->get("/projects/{$p->id}/monitoring?days=90&compare=1")->assertOk()->assertSee('previous period');
        $outsider = $this->createProject()->owner;
        $this->actingAs($outsider)->get("/projects/{$p->id}/monitoring")->assertNotFound();
        $this->actingAs($outsider)->get("/projects/{$p->id}/alerts")->assertNotFound();
        auth()->logout();
        $this->get("/projects/{$p->id}/alerts")->assertRedirect('/login');
    }

    public function test_an_empty_project_shows_the_empty_states(): void
    {
        $p = $this->createProject();
        $this->actingAs($p->owner)->get("/projects/{$p->id}/monitoring")->assertOk()->assertSee('No monitoring data yet');
        $this->actingAs($p->owner)->get("/projects/{$p->id}/alerts")->assertOk()->assertSee('No alerts here');
    }

    public function test_only_owner_and_manager_acknowledge_or_resolve(): void
    {
        $p = $this->createProject();
        $a = $this->alert($p);
        foreach ([Role::Viewer, Role::Editor] as $role) {
            $u = $this->userWithRole($p, $role);
            $this->actingAs($u)->post("/projects/{$p->id}/alerts/{$a->id}/acknowledge")->assertForbidden();
            $this->actingAs($u)->post("/projects/{$p->id}/alerts/{$a->id}/resolve")->assertForbidden();
            $this->actingAs($u)->get("/projects/{$p->id}/alerts")->assertDontSee('Acknowledge</button>', false);
        }
        $manager = $this->userWithRole($p, Role::SeoManager);
        $this->actingAs($manager)->post("/projects/{$p->id}/alerts/{$a->id}/acknowledge")->assertRedirect();
        $this->assertSame('acknowledged', $a->fresh()->status);
        $this->actingAs($p->owner)->post("/projects/{$p->id}/alerts/{$a->id}/resolve")->assertRedirect();
        $this->assertSame('resolved', $a->fresh()->status);
        $this->actingAs($p->owner)->get("/projects/{$p->id}/alerts?status=resolved")->assertSee('resolved by a person');
    }

    public function test_another_projects_alert_is_not_found(): void
    {
        $p = $this->createProject();
        $other = $this->createProject();
        $a = $this->alert($other);
        $this->actingAs($p->owner)->post("/projects/{$p->id}/alerts/{$a->id}/resolve")->assertNotFound();
        $this->actingAs($p->owner)->get("/projects/{$p->id}/alerts")->assertDontSee('Pages broke');
        $this->assertSame('open', $a->fresh()->status);
    }

    public function test_filters_and_alert_text_is_escaped(): void
    {
        $p = $this->createProject();
        $this->alert($p, '<script>alert(1)</script>');
        app(AlertService::class)->raise($p, AlertType::RankingGain, AlertSeverity::Info, 'Good news', 'Up', [], 'kw');
        $this->actingAs($p->owner)->get("/projects/{$p->id}/alerts")->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->actingAs($p->owner)->get("/projects/{$p->id}/alerts?severity=info")->assertSee('Good news')->assertDontSee('&lt;script&gt;', false);
        $this->actingAs($p->owner)->get("/projects/{$p->id}/alerts?type=bogus&status=bogus&severity=bogus")->assertOk();
    }

    public function test_each_member_saves_their_own_preferences(): void
    {
        $p = $this->createProject();
        $viewer = $this->userWithRole($p, Role::Viewer);
        $this->actingAs($viewer)->get("/projects/{$p->id}/alerts/preferences")->assertOk()->assertSee('Notification settings');
        $this->actingAs($viewer)->post("/projects/{$p->id}/alerts/preferences", ['in_app' => ['traffic_drop' => '1'], 'email' => ['traffic_drop' => '1', 'bogus' => '1'], 'digest' => '1'])
            ->assertRedirect("/projects/{$p->id}/alerts/preferences");
        $this->assertTrue(AlertPreference::query()->where('user_id', $viewer->id)->where('type', 'traffic_drop')->value('email_enabled'));
        $this->assertFalse(AlertPreference::query()->where('user_id', $viewer->id)->where('type', 'execution_failed')->value('in_app_enabled'));
        $this->assertTrue(AlertPreference::query()->where('user_id', $viewer->id)->where('type', '*')->value('digest'));
        $this->assertSame(0, AlertPreference::query()->where('user_id', $p->owner->id)->count());
        $this->assertSame(0, AlertPreference::query()->where('type', 'bogus')->count());
    }

    public function test_notifications_page_and_bell(): void
    {
        $p = $this->createProject();
        $this->alert($p);
        $this->actingAs($p->owner)->get("/projects/{$p->id}/monitoring")->assertSee('Notifications: 1 unread');
        $this->actingAs($p->owner)->get('/notifications')->assertOk()->assertSee('Pages broke')->assertSee("/projects/{$p->id}/alerts?open=", false);
        $this->actingAs($p->owner)->post('/notifications/read')->assertRedirect();
        $this->assertSame(0, $p->owner->unreadNotifications()->count());
    }

    public function test_impact_shows_before_and_after_for_a_completed_change(): void
    {
        $p = $this->createProject();
        $a = $this->makeAction($p, S::Approved);
        app(ActionWorkflow::class)->transition($a, S::Executing, null, null, ['lock_token' => 't']);
        app(ActionWorkflow::class)->transition($a->fresh(), S::Completed, null, 'done', ['completed_at' => now()->subDays(10), 'lock_token' => null]);
        $this->insertSearch($p, [
            $this->searchRow($this->day(15), 'a', $a->target_ref, 5, 100, 9.0),
            $this->searchRow($this->day(5), 'a', $a->target_ref, 20, 200, 4.0),
        ]);
        $this->actingAs($this->userWithRole($p, Role::Viewer))->getJson("/projects/{$p->id}/actions/{$a->id}/impact")->assertOk()
            ->assertJsonPath('before.clicks', 5)->assertJsonPath('after.clicks', 20)->assertJsonPath('after_days', 10)->assertJsonFragment(['ok' => true]);
        $this->assertStringContainsString('correlation, not proof', $this->actingAs($p->owner)->getJson("/projects/{$p->id}/actions/{$a->id}/impact")->json('note'));

        $open = $this->makeAction($p, S::Approved, ['target_ref' => 'https://'.$p->domain.'/products/q']);
        $this->actingAs($p->owner)->getJson("/projects/{$p->id}/actions/{$open->id}/impact")->assertOk()->assertJsonPath('ok', false);
        $this->actingAs($this->createProject()->owner)->getJson("/projects/{$p->id}/actions/{$a->id}/impact")->assertNotFound();
    }

    public function test_the_sidebar_links_monitoring(): void
    {
        $p = $this->createProject();
        $this->actingAs($p->owner)->get('/monitoring')->assertRedirect("/projects/{$p->id}/monitoring");
        $this->actingAs($p->owner)->get("/projects/{$p->id}/alerts")->assertSee('Monitoring &amp; Alerts', false);
    }
}
