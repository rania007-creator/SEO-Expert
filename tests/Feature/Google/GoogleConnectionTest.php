<?php

namespace Tests\Feature\Google;

use App\Enums\IntegrationStatus;
use App\Enums\Role;
use App\Jobs\Google\SyncGoogleDataJob;
use App\Models\Integration;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Google\GoogleIntegrationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsGoogleData;
use Tests\TestCase;

/** M5.2 / M5.4 / M5.7 UI actions: roles, property choice and its warnings, Sync now, disconnect, page states. */
class GoogleConnectionTest extends TestCase
{
    use BuildsGoogleData, RefreshDatabase;

    /** Project-scoped Module 5 routes whose roles this class checks (google.index is in the main matrix). */
    public const ROUTE_NAMES = ['google.data', 'google.rows', 'google.status', 'google.export', 'google.connect', 'google.sync', 'google.properties', 'google.properties.refresh', 'google.disconnect'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSearch()->reset();
        $this->fakeAnalytics()->reset();
    }

    public function test_role_matrix_for_every_action(): void
    {
        Queue::fake();
        Http::fake();
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $expect = [
            // role => [sync, save properties, refresh properties, disconnect]
            'owner' => [302, 302, 302, 302], 'seo_manager' => [302, 403, 403, 403], 'editor' => [403, 403, 403, 403], 'viewer' => [403, 403, 403, 403],
        ];
        foreach ($expect as $roleName => $codes) {
            $user = $this->userWithRole($p, Role::from($roleName));
            $calls = [
                ['post', route('google.sync', $p), []],
                ['post', route('google.properties', $p), ['gsc_property' => 'sc-domain:example-shop.com']],
                ['post', route('google.properties.refresh', $p), []],
                ['delete', route('google.disconnect', $p), ['keep_data' => 'keep']],
            ];
            foreach ($calls as $i => [$method, $url, $data]) {
                $this->actingAs($user)->{$method}($url, $data)->assertStatus($codes[$i], "$roleName $method $url");
                $integration->refresh();
                if ($i === 3 && $codes[$i] === 302) {
                    $integration->forceFill(['status' => IntegrationStatus::Connected])->save();   // let the owner's disconnect not affect the next roles
                }
            }
        }
    }

    public function test_non_members_guests_and_super_admins_get_nothing(): void
    {
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $stranger = User::factory()->create();

        foreach ([route('google.index', $p), route('google.data', [$p, 'from' => '2026-01-01', 'to' => '2026-01-02']), route('google.status', $p)] as $url) {
            $this->actingAs($stranger)->get($url)->assertNotFound();
            $this->actingAs($this->superAdmin())->get($url)->assertNotFound();
        }
        $this->actingAs($stranger)->post(route('google.sync', $p))->assertNotFound();
        $this->actingAs($stranger)->delete(route('google.disconnect', $p), ['keep_data' => 'delete'])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->get(route('google.index', $p))->assertRedirect('/login');
        $this->assertSame(IntegrationStatus::Connected, $integration->refresh()->status);
    }

    public function test_an_unverified_project_cannot_open_the_pages(): void
    {
        $p = $this->createProject(verified: false);

        $this->actingAs($p->owner)->get(route('google.index', $p))->assertForbidden();
        $this->actingAs($p->owner)->post(route('google.connect', $p))->assertForbidden();
    }

    public function test_the_page_shows_each_connection_state(): void
    {
        $p = $this->createProject();
        $owner = $this->actingAs($p->owner);

        $owner->get(route('google.index', $p))->assertOk()->assertSee('Connect Google')->assertDontSee('Not wired')->assertDontSee('Static preview');
        $this->assertSame('not_connected', $owner->get(route('google.index', $p))->viewData('google')['state']);

        $integration = $this->connectedIntegration($p, withProperty: false);
        $this->assertSame('needs_property', $owner->get(route('google.index', $p))->viewData('google')['state']);

        $integration->forceFill(['property_identifier' => 'sc-domain:example-shop.com'])->save();
        $this->assertSame('no_data', $owner->get(route('google.index', $p))->viewData('google')['state']);

        $this->insertSearch($p, [['date' => $this->day(3), 'query' => 'x', 'page' => 'https://example-shop.com/', 'clicks' => 1, 'impressions' => 2, 'position' => 1]]);
        $this->assertSame('connected', $owner->get(route('google.index', $p))->viewData('google')['state']);

        SyncRun::create(['integration_id' => $integration->id, 'project_id' => $p->id, 'type' => 'manual', 'status' => SyncRun::RUNNING, 'chunks_total' => 4, 'chunks_done' => 1]);
        $google = $owner->get(route('google.index', $p))->viewData('google');
        $this->assertSame('syncing_data', $google['state']);
        $this->assertSame(25, $google['sync']['pct']);
        $this->assertSame(['active' => true, 'chunks_done' => 1, 'chunks_total' => 4, 'pct' => 25, 'status' => 'running', 'rows' => 0], $owner->getJson(route('google.status', $p))->json());

        $integration->forceFill(['status' => IntegrationStatus::Revoked])->save();
        $this->assertSame('revoked', $owner->get(route('google.index', $p))->viewData('google')['state']);
    }

    public function test_the_page_flags_follow_the_role(): void
    {
        $integration = $this->connectedIntegration();
        $p = $integration->project;

        $can = fn (Role $r) => $this->actingAs($this->userWithRole($p, $r))->get(route('google.index', $p))->viewData('google')['can'];

        $this->assertSame(['connect' => true, 'sync' => true], $can(Role::Owner));
        $this->assertSame(['connect' => false, 'sync' => true], $can(Role::SeoManager));
        $this->assertSame(['connect' => false, 'sync' => false], $can(Role::Viewer));
    }

    public function test_saving_a_matching_property_stores_it_and_starts_the_first_import(): void
    {
        $integration = $this->connectedIntegration(withProperty: false);
        $p = $integration->project;
        $this->fakeSearch()->rows = [$this->searchRow($this->day(3), 'shoes', 'https://example-shop.com/', 5, 100, 4.0)];

        $this->actingAs($p->owner)->post(route('google.properties', $p), ['gsc_property' => 'sc-domain:example-shop.com', 'ga_property' => 'properties/318204455'])
            ->assertRedirect(route('google.index', $p))->assertSessionHas('success');

        $integration->refresh();
        $this->assertSame('sc-domain:example-shop.com', $integration->property_identifier);
        $this->assertSame('properties/318204455', $integration->gaProperty()['id']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'integration.properties_updated', 'project_id' => $p->id]);
        // The queue runs synchronously in tests: the import has already happened.
        $this->assertSame(1, DB::table('search_metrics')->count());
        $this->assertSame(1, SyncRun::where('status', SyncRun::SUCCESS)->count());
    }

    public function test_a_property_of_another_site_a_low_permission_or_an_unknown_one_is_refused(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration(withProperty: false);
        $p = $integration->project;

        foreach (['https://other-brand.net/', 'sc-domain:old-shop.org', 'sc-domain:not-listed.com'] as $bad) {
            $this->actingAs($p->owner)->from(route('google.index', $p))->post(route('google.properties', $p), ['gsc_property' => $bad])->assertSessionHasErrors('gsc_property');
        }
        $this->actingAs($p->owner)->post(route('google.properties', $p), ['gsc_property' => 'sc-domain:example-shop.com', 'ga_property' => 'properties/999'])->assertSessionHasErrors('ga_property');
        $this->actingAs($p->owner)->post(route('google.properties', $p), [])->assertSessionHasErrors('gsc_property');

        $this->assertNull($integration->refresh()->property_identifier);
        Queue::assertNothingPushed();
    }

    public function test_changing_the_property_replaces_the_old_data(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $integration->forceFill(['search_synced_through' => $this->day(2), 'meta' => array_merge($integration->meta, ['properties' => ['gsc' => [
            ['id' => 'sc-domain:example-shop.com', 'type' => 'Domain', 'level' => 'siteOwner', 'level_ok' => true, 'mismatch' => false],
            ['id' => 'https://www.example-shop.com/', 'type' => 'URL prefix', 'level' => 'siteOwner', 'level_ok' => true, 'mismatch' => false],
        ], 'ga4' => []]])])->save();
        $this->insertSearch($p, [['date' => $this->day(3), 'query' => 'x', 'page' => 'https://example-shop.com/', 'clicks' => 1, 'impressions' => 2, 'position' => 1]]);

        $this->actingAs($p->owner)->post(route('google.properties', $p), ['gsc_property' => 'https://www.example-shop.com/'])->assertSessionHas('success');

        $this->assertSame(0, DB::table('search_metrics')->count());
        $this->assertNull($integration->refresh()->search_synced_through);
        Queue::assertPushed(SyncGoogleDataJob::class);
    }

    public function test_sync_now_queues_one_job_and_refuses_a_second_while_it_runs(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $manager = $this->userWithRole($p, Role::SeoManager);

        $this->actingAs($manager)->post(route('google.sync', $p))->assertSessionHas('success');
        $this->actingAs($manager)->post(route('google.sync', $p))->assertSessionHas('error');

        Queue::assertPushed(SyncGoogleDataJob::class, 1);
        $run = SyncRun::firstOrFail();
        $this->assertSame($manager->id, $run->requested_by);
        $this->assertSame(SyncRun::QUEUED, $run->status);
    }

    public function test_a_dead_run_does_not_block_a_new_sync_forever(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration();
        $stale = SyncRun::create(['integration_id' => $integration->id, 'project_id' => $integration->project_id, 'type' => 'manual', 'status' => SyncRun::RUNNING]);
        $stale->forceFill(['created_at' => now()->subHours(5)])->save();

        $this->assertNotNull(app(GoogleIntegrationService::class)->requestSync($integration, null));
    }

    public function test_sync_now_is_rate_limited(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration();
        $p = $integration->project;

        foreach (range(1, 3) as $_) {
            $this->actingAs($p->owner)->post(route('google.sync', $p))->assertRedirect();
            SyncRun::query()->update(['status' => SyncRun::SUCCESS]);
        }
        $this->actingAs($p->owner)->post(route('google.sync', $p))->assertStatus(429);
    }

    public function test_sync_needs_a_property(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration(withProperty: false);

        $this->actingAs($integration->project->owner)->post(route('google.sync', $integration->project))->assertSessionHas('error');
        Queue::assertNothingPushed();
    }

    public function test_disconnect_keeps_the_data_and_deletes_the_credentials(): void
    {
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response('', 200)]);
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $this->insertSearch($p, [['date' => $this->day(3), 'query' => 'x', 'page' => 'https://example-shop.com/', 'clicks' => 1, 'impressions' => 2, 'position' => 1]]);

        $this->actingAs($p->owner)->delete(route('google.disconnect', $p), ['keep_data' => 'keep'])->assertRedirect(route('google.index', $p))->assertSessionHas('success');

        $integration->refresh();
        $this->assertSame(IntegrationStatus::Disconnected, $integration->status);
        $this->assertNull($integration->credentials);
        $this->assertNull(DB::table('integrations')->value('credentials'));
        $this->assertSame(1, DB::table('search_metrics')->count());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth2.googleapis.com/revoke') && $r['token'] === '1//test-refresh-token');
        $this->assertDatabaseHas('audit_logs', ['event' => 'integration.disconnected', 'project_id' => $p->id]);
        // Reports stay readable and the page offers to connect again.
        $this->actingAs($p->owner)->get(route('google.index', $p))->assertOk()->assertSee('Connect Google');
        $this->assertTrue($this->actingAs($p->owner)->get(route('google.index', $p))->viewData('google')['hasData']);
    }

    public function test_disconnect_can_delete_the_imported_data_and_works_when_google_is_unreachable(): void
    {
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response('', 500)]);
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $other = $this->createProject(attributes: ['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        foreach ([$p, $other] as $project) {
            $this->insertSearch($project, [['date' => $this->day(3), 'query' => 'x', 'page' => 'https://example-shop.com/', 'clicks' => 1, 'impressions' => 2, 'position' => 1]]);
        }
        DB::table('analytics_metrics')->insert(['project_id' => $p->id, 'date' => $this->day(3), 'kind' => 'total', 'dimension' => '', 'dimension_hash' => sha1(''), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($p->owner)->delete(route('google.disconnect', $p), ['keep_data' => 'delete'])->assertSessionHas('success');

        $this->assertSame(0, DB::table('search_metrics')->where('project_id', $p->id)->count());
        $this->assertSame(0, DB::table('analytics_metrics')->count());
        $this->assertSame(1, DB::table('search_metrics')->where('project_id', $other->id)->count());   // another project is untouched
        $this->assertSame(IntegrationStatus::Disconnected, $integration->refresh()->status);
    }

    public function test_disconnect_needs_a_valid_choice(): void
    {
        $integration = $this->connectedIntegration();

        $this->actingAs($integration->project->owner)->delete(route('google.disconnect', $integration->project), ['keep_data' => 'maybe'])->assertSessionHasErrors('keep_data');
        $this->assertSame(IntegrationStatus::Connected, $integration->refresh()->status);
    }

    public function test_a_disconnected_integration_is_never_synced(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration();
        app(GoogleIntegrationService::class)->disconnect($integration, $integration->project->owner, false);

        $this->artisan('google:sync')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    public function test_the_property_domain_matcher(): void
    {
        $m = fn ($p) => GoogleIntegrationService::propertyMatchesDomain($p, 'example-shop.com');

        $this->assertTrue($m('sc-domain:example-shop.com'));
        $this->assertTrue($m('https://www.example-shop.com/'));
        $this->assertTrue($m('https://blog.example-shop.com/'));
        $this->assertTrue($m('http://example-shop.com:8080/x'));
        $this->assertFalse($m('https://other-brand.net/'));
        $this->assertFalse($m('sc-domain:notexample-shop.com'));
        $this->assertFalse($m('https://example-shop.com.evil.net/'));
        $this->assertFalse($m(''));
    }

    public function test_one_integration_per_project_is_enforced_by_the_database(): void
    {
        $integration = $this->connectedIntegration();

        $this->expectException(UniqueConstraintViolationException::class);
        Integration::create(['project_id' => $integration->project_id, 'provider' => $integration->provider, 'status' => IntegrationStatus::Connected]);
    }

    public function test_a_finished_import_that_returned_no_rows_is_reported_as_empty_not_as_pending(): void
    {
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $owner = $this->actingAs($p->owner);

        $this->assertFalse($owner->get(route('google.index', $p))->viewData('google')['importedEmpty']);

        SyncRun::create(['integration_id' => $integration->id, 'project_id' => $p->id, 'type' => 'backfill', 'status' => SyncRun::SUCCESS, 'chunks_total' => 2, 'chunks_done' => 2]);
        $this->assertTrue($owner->get(route('google.index', $p))->viewData('google')['importedEmpty']);
    }

    public function test_the_analytics_switch_is_stored_and_never_affects_search_console(): void
    {
        Queue::fake();
        $integration = $this->connectedIntegration(withProperty: false);
        $p = $integration->project;
        $owner = $this->actingAs($p->owner);
        $save = fn (array $extra) => $owner->post(route('google.properties', $p), ['gsc_property' => 'sc-domain:example-shop.com'] + $extra)->assertRedirect(route('google.index', $p));

        // Default: Analytics is on (not disabled), even with no GA4 property chosen.
        $this->assertFalse($owner->get(route('google.index', $p))->viewData('google')['connection']['analytics_disabled']);

        // Checked: Analytics off, a submitted GA4 property is ignored; Search Console is saved.
        $save(['analytics_disabled' => '1', 'ga_property' => 'properties/318204455']);
        $integration->refresh();
        $this->assertSame('sc-domain:example-shop.com', $integration->property_identifier);
        $this->assertNull($integration->gaProperty());
        $this->assertTrue($owner->get(route('google.index', $p))->viewData('google')['connection']['analytics_disabled']);

        // Unchecked (hidden field 0): Analytics on again and a GA4 property can be chosen; it persists across page loads.
        $save(['analytics_disabled' => '0', 'ga_property' => 'properties/318204455']);
        $integration->refresh();
        $this->assertSame('properties/318204455', $integration->gaProperty()['id']);
        $connection = $owner->get(route('google.index', $p))->viewData('google')['connection'];
        $this->assertFalse($connection['analytics_disabled']);
        $this->assertSame('properties/318204455', $connection['ga_property']['id']);

        // Unchecked with no GA4 property available: stays enabled, nothing forced.
        $save(['analytics_disabled' => '0']);
        $this->assertFalse($owner->get(route('google.index', $p))->viewData('google')['connection']['analytics_disabled']);
        $this->assertNull($integration->refresh()->gaProperty());
        $this->assertSame('sc-domain:example-shop.com', $integration->property_identifier);
    }
}
