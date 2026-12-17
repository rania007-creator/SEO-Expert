<?php

declare(strict_types=1);

namespace Tests\Feature\Competitors;

use App\Enums\Role;
use App\Jobs\Competitors\CompetitorCrawlJob;
use App\Models\AuditLog;
use App\Models\Competitor;
use App\Models\CompetitorSuggestion;
use App\Models\ContentGap;
use App\Models\KeywordGap;
use App\Models\Project;
use App\Models\User;
use App\Services\Competitors\CompetitorRefreshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsCompetitorData;
use Tests\TestCase;

/** Module 7 over HTTP: page, JSON, competitor management, gap status, export, roles, isolation, refresh limits. */
class CompetitorsHttpTest extends TestCase
{
    use BuildsCompetitorData, RefreshDatabase;

    /** Every Module 7 project route besides the page itself (the authorization matrix test requires each one to be listed as covered). */
    public const ROUTE_NAMES = ['competitors.data', 'competitors.export', 'competitors.store', 'competitors.refresh', 'competitors.suggestions.accept', 'competitors.suggestions.dismiss',
        'competitors.keyword-gaps.update', 'competitors.content-gaps.update', 'competitors.update', 'competitors.destroy', 'competitors.refresh.one'];

    private function url(Project $p, string $path = ''): string
    {
        return "/projects/{$p->id}/competitors{$path}";
    }

    /** Project with crawled competitors, gaps and a provider keyword gap. */
    private function seeded(): Project
    {
        $project = $this->newProject();
        $this->ourCrawl($project);
        [$a, $b] = $this->serveCompetitorSites($this->fake());
        $this->makeCompetitor($project, $a);
        $this->makeCompetitor($project, $b);
        app(CompetitorRefreshService::class)->run($project);

        return $project;
    }

    public function test_page_shows_real_data_to_every_member_and_no_preview_notice(): void
    {
        $p = $this->seeded();
        foreach ([Role::Owner, Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            $this->actingAs($this->userWithRole($p, $role))->get($this->url($p))->assertOk()->assertSee('competitorsModule', false)->assertSee('Alpha-trail', false)->assertDontSee('Static preview')->assertDontSee('TrailForge');
        }
        $cp = $this->actingAs($p->owner)->get($this->url($p))->viewData('cp');
        $this->assertTrue($cp['meta']['can_manage']);
        $this->assertFalse($cp['meta']['provider']);
        $this->assertCount(2, $cp['competitors']);
        $this->assertNotEmpty($cp['content_gaps']);
        $this->assertSame([], $cp['keyword_gaps']);
        $this->assertFalse($this->actingAs($this->userWithRole($p, Role::Editor))->get($this->url($p))->viewData('cp')['meta']['can_manage']);
    }

    public function test_data_endpoint_has_the_documented_shape(): void
    {
        $p = $this->seeded();
        $cp = $this->actingAs($p->owner)->getJson($this->url($p, '/data'))->assertOk()->json();

        foreach (['id', 'name', 'domain', 'source', 'status', 'crawl', 'last_crawled', 'pages_found', 'keywords_found', 'shared_keywords', 'avg_position', 'note', 'topics', 'pages'] as $key) {
            $this->assertArrayHasKey($key, $cp['competitors'][0]);
        }
        foreach (['id', 'topic', 'intent', 'cluster', 'competitors', 'related_pages', 'content_type', 'action', 'similarity', 'our_page', 'title', 'slug', 'missing', 'score', 'status'] as $key) {
            $this->assertArrayHasKey($key, $cp['content_gaps'][0]);
        }
        $ids = array_column($cp['competitors'], 'id');
        foreach ($cp['content_gaps'] as $gap) {
            $this->assertSame([], array_diff($gap['competitors'], $ids));
            $this->assertContains($gap['action'], array_keys($cp['actions']));
            $this->assertContains($gap['content_type'], array_keys($cp['content_types']));
            $this->assertContains($gap['intent'], array_keys($cp['intents']));
        }
        $this->assertSame(5, $cp['meta']['plan_limit']);
    }

    public function test_guest_and_non_member_cannot_reach_anything(): void
    {
        $p = $this->seeded();
        $this->get($this->url($p))->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($this->url($p))->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson($this->url($p), ['domain' => 'x-site.com'])->assertNotFound();
        $this->actingAs($this->superAdmin())->getJson($this->url($p, '/data'))->assertNotFound();
    }

    public function test_adding_a_competitor_normalises_the_domain_queues_a_crawl_and_audits(): void
    {
        Queue::fake();
        $p = $this->newProject();
        $res = $this->actingAs($p->owner)->postJson($this->url($p), ['domain' => 'https://www.Rival-Site.com/some/path?x=1', 'name' => '  <b>Rival</b>  '])->assertCreated();

        $c = Competitor::where('project_id', $p->id)->firstOrFail();
        $this->assertSame('rival-site.com', $c->domain);
        $this->assertSame('https://rival-site.com', $c->base_url);
        $this->assertSame('Rival', $c->name);                       // tags stripped
        $this->assertSame('queued', $c->crawl_status);
        $this->assertSame('manual', $c->source);
        $this->assertSame('rival-site.com', $res->json('competitors.0.domain'));
        Queue::assertPushedOn('crawl', CompetitorCrawlJob::class, fn ($job) => $job->projectId === $p->id && $job->competitorId === $c->id);
        $this->assertSame(1, AuditLog::where('event', 'competitor.added')->count());
    }

    public function test_adding_is_validated(): void
    {
        Queue::fake();
        $p = $this->newProject();
        $post = fn ($d) => $this->actingAs($p->owner)->postJson($this->url($p), ['domain' => $d]);

        $post('')->assertStatus(422)->assertJsonValidationErrors('domain');
        $post('not a domain')->assertStatus(422)->assertJsonValidationErrors('domain');
        $post('127.0.0.1')->assertStatus(422)->assertJsonValidationErrors('domain');
        $post('localhost')->assertStatus(422)->assertJsonValidationErrors('domain');
        $post('intranet.local')->assertStatus(422)->assertJsonValidationErrors('domain');
        $post('javascript:alert(1)')->assertStatus(422)->assertJsonValidationErrors('domain');
        $post('https://www.example-shop.com/page')->assertStatus(422)->assertJsonPath('errors.domain.0', 'A competitor cannot be your own website.');
        $post('rival-site.com')->assertCreated();
        $post('www.rival-site.com')->assertStatus(422)->assertJsonPath('errors.domain.0', 'This competitor is already in the list.');
        $this->assertSame(1, Competitor::count());
    }

    public function test_plan_limit_is_enforced(): void
    {
        Queue::fake();
        $p = $this->newProject();
        config(['seo.competitors.max_per_project' => 2]);
        foreach (['one-site.com', 'two-site.com'] as $d) {
            $this->actingAs($p->owner)->postJson($this->url($p), ['domain' => $d])->assertCreated();
        }
        $this->actingAs($p->owner)->postJson($this->url($p), ['domain' => 'three-site.com'])->assertStatus(422)->assertJsonPath('errors.domain.0', 'Your plan allows 2 competitors. Remove one first.');
        $this->assertSame(2, $this->actingAs($p->owner)->getJson($this->url($p, '/data'))->json('meta.plan_limit'));
    }

    public function test_only_owner_and_seo_manager_can_change_things(): void
    {
        Queue::fake();
        $p = $this->seeded();
        $c = Competitor::where('project_id', $p->id)->first();
        $kg = KeywordGap::create(['project_id' => $p->id, 'keyword' => 'k', 'normalized' => 'k', 'competitors' => [['id' => $c->id, 'position' => 3]], 'score' => 50]);
        $cg = ContentGap::where('project_id', $p->id)->first();
        foreach ([Role::Editor, Role::Viewer] as $role) {
            $u = $this->userWithRole($p, $role);
            $this->actingAs($u)->postJson($this->url($p), ['domain' => 'new-site.com'])->assertForbidden();
            $this->actingAs($u)->patchJson($this->url($p, "/{$c->id}"), ['status' => 'disabled'])->assertForbidden();
            $this->actingAs($u)->deleteJson($this->url($p, "/{$c->id}"))->assertForbidden();
            $this->actingAs($u)->postJson($this->url($p, '/refresh'))->assertForbidden();
            $this->actingAs($u)->postJson($this->url($p, "/{$c->id}/refresh"))->assertForbidden();
            $this->actingAs($u)->patchJson($this->url($p, "/keyword-gaps/{$kg->id}"), ['status' => 'planned'])->assertForbidden();
            $this->actingAs($u)->patchJson($this->url($p, "/content-gaps/{$cg->id}"), ['status' => 'planned'])->assertForbidden();
            $this->actingAs($u)->deleteJson($this->url($p, '/suggestions/1'))->assertForbidden();
            $this->actingAs($u)->getJson($this->url($p, '/data'))->assertOk();
            $this->actingAs($u)->get($this->url($p, '/export/keyword-gaps'))->assertOk();
        }
        $manager = $this->userWithRole($p, Role::SeoManager);
        $this->actingAs($manager)->patchJson($this->url($p, "/content-gaps/{$cg->id}"), ['status' => 'planned'])->assertOk();
    }

    public function test_gap_status_is_saved_and_validated(): void
    {
        $p = $this->seeded();
        $cg = ContentGap::where('project_id', $p->id)->first();
        $kg = KeywordGap::create(['project_id' => $p->id, 'keyword' => 'k', 'normalized' => 'k', 'competitors' => [], 'score' => 50]);

        $this->actingAs($p->owner)->patchJson($this->url($p, "/content-gaps/{$cg->id}"), ['status' => 'dismissed'])->assertOk()->assertJson(['id' => $cg->id, 'status' => 'dismissed']);
        $this->assertSame('dismissed', $cg->refresh()->status);
        $this->actingAs($p->owner)->patchJson($this->url($p, "/keyword-gaps/{$kg->id}"), ['status' => 'planned'])->assertOk();
        $this->assertSame('planned', $kg->refresh()->status);
        $this->actingAs($p->owner)->patchJson($this->url($p, "/content-gaps/{$cg->id}"), ['status' => 'deleted'])->assertStatus(422);
        $this->actingAs($p->owner)->patchJson($this->url($p, "/content-gaps/{$cg->id}"), [])->assertStatus(422);
    }

    public function test_switching_off_and_removing_update_the_gaps(): void
    {
        Queue::fake();
        $p = $this->seeded();
        $c = Competitor::where('project_id', $p->id)->orderBy('id')->first();
        $this->assertSame(2, ContentGap::where('project_id', $p->id)->count());

        $this->actingAs($p->owner)->patchJson($this->url($p, "/{$c->id}"), ['status' => 'disabled'])->assertOk()->assertJsonPath('competitors.0.status', 'disabled');
        // One competitor left: the topics that two of them covered are no longer "covered by two", and one competitor with one page is not enough.
        $this->assertSame(0, ContentGap::where('project_id', $p->id)->count());
        $this->actingAs($p->owner)->patchJson($this->url($p, "/{$c->id}"), ['status' => 'bogus'])->assertStatus(422);

        $this->actingAs($p->owner)->patchJson($this->url($p, "/{$c->id}"), ['status' => 'active'])->assertOk();
        $this->assertSame(2, ContentGap::where('project_id', $p->id)->count());

        $this->actingAs($p->owner)->deleteJson($this->url($p, "/{$c->id}"))->assertOk()->assertJsonCount(1, 'competitors');
        $this->assertDatabaseMissing('competitors', ['id' => $c->id]);
        $this->assertDatabaseMissing('competitor_pages', ['competitor_id' => $c->id]);
        $this->assertSame(0, ContentGap::where('project_id', $p->id)->count());
        $this->assertSame(1, AuditLog::where('event', 'competitor.removed')->count());
        $this->assertSame(2, AuditLog::whereIn('event', ['competitor.disabled', 'competitor.enabled'])->count());
    }

    public function test_competitors_and_gaps_of_another_project_are_404(): void
    {
        Queue::fake();
        $p = $this->seeded();
        $other = $this->createProject();
        $oc = $this->makeCompetitor($other, 'other-rival.com');
        $og = KeywordGap::create(['project_id' => $other->id, 'keyword' => 'x', 'normalized' => 'x', 'competitors' => [], 'score' => 10]);
        $ocg = ContentGap::create(['project_id' => $other->id, 'topic' => 't', 'topic_hash' => sha1('t'), 'competitor_ids' => [], 'content_type' => 'guide', 'action' => 'create_new', 'title' => 't', 'slug' => '/t']);
        $os = CompetitorSuggestion::create(['project_id' => $other->id, 'domain' => 'sugg.com', 'name' => 'Sugg']);

        $this->actingAs($p->owner)->patchJson($this->url($p, "/{$oc->id}"), ['status' => 'disabled'])->assertNotFound();
        $this->actingAs($p->owner)->deleteJson($this->url($p, "/{$oc->id}"))->assertNotFound();
        $this->actingAs($p->owner)->postJson($this->url($p, "/{$oc->id}/refresh"))->assertNotFound();
        $this->actingAs($p->owner)->patchJson($this->url($p, "/keyword-gaps/{$og->id}"), ['status' => 'planned'])->assertNotFound();
        $this->actingAs($p->owner)->patchJson($this->url($p, "/content-gaps/{$ocg->id}"), ['status' => 'planned'])->assertNotFound();
        $this->actingAs($p->owner)->postJson($this->url($p, "/suggestions/{$os->id}/accept"))->assertNotFound();
        $this->assertSame('open', $og->refresh()->status);
        $this->assertSame('active', $oc->refresh()->status);
    }

    public function test_refresh_queues_jobs_and_is_rate_limited(): void
    {
        Queue::fake();
        $p = $this->seeded();
        $this->actingAs($p->owner)->postJson($this->url($p, '/refresh'))->assertStatus(422)->assertJsonPath('message', 'Refreshed a moment ago. Try again in a few minutes.');

        $this->travel(11)->minutes();
        $this->actingAs($p->owner)->postJson($this->url($p, '/refresh'))->assertStatus(202)->assertJsonPath('meta.busy', true);
        Queue::assertPushed(CompetitorCrawlJob::class, 2);
        $this->assertSame(['queued', 'queued'], Competitor::where('project_id', $p->id)->pluck('crawl_status')->all());

        // Already running: nothing more is queued.
        $this->actingAs($p->owner)->postJson($this->url($p, '/refresh'))->assertStatus(422)->assertJsonPath('message', 'A refresh is already running.');
        Queue::assertPushed(CompetitorCrawlJob::class, 2);
    }

    public function test_a_lost_refresh_shows_as_failed_and_can_be_started_again(): void
    {
        Queue::fake();
        $p = $this->seeded();
        $c = Competitor::where('project_id', $p->id)->first();
        $c->forceFill(['crawl_status' => 'running'])->save();
        $this->travel(2)->hours();

        $this->assertSame('failed', collect($this->actingAs($p->owner)->getJson($this->url($p, '/data'))->json('competitors'))->firstWhere('id', $c->id)['crawl']);
        $this->actingAs($p->owner)->postJson($this->url($p, "/{$c->id}/refresh"))->assertStatus(202);
    }

    public function test_refresh_of_a_switched_off_competitor_is_refused(): void
    {
        Queue::fake();
        $p = $this->seeded();
        $c = Competitor::where('project_id', $p->id)->first();
        $c->update(['status' => 'disabled']);

        $this->actingAs($p->owner)->postJson($this->url($p, "/{$c->id}/refresh"))->assertStatus(422);
    }

    public function test_suggestions_come_from_the_provider_and_can_be_accepted_or_dismissed(): void
    {
        Queue::fake();
        $p = $this->newProject();
        $this->makeCompetitor($p, 'already-added.com');
        $fake = $this->connectProvider($p);
        $fake->competitors = [['domain' => 'peakmile.com', 'shared_keywords' => 212, 'overlap' => 38], ['domain' => 'hikehaven.net', 'shared_keywords' => 158, 'overlap' => 27],
            ['domain' => 'already-added.com', 'shared_keywords' => 99, 'overlap' => 10], ['domain' => 'example-shop.com', 'shared_keywords' => 5, 'overlap' => 1], ['domain' => '10.0.0.1', 'shared_keywords' => 1, 'overlap' => 1]];
        $this->serveSite($this->fake(), 'already-added.com', ['/' => ['Home', [], 'x']]);
        app(CompetitorRefreshService::class)->run($p);

        $sugg = $this->actingAs($p->owner)->getJson($this->url($p, '/data'))->assertOk()->json('suggestions');
        $this->assertSame(['peakmile.com', 'hikehaven.net'], array_column($sugg, 'domain'));      // own site, existing competitor and the IP address are left out
        $this->assertSame(212, $sugg[0]['shared_keywords']);

        $this->actingAs($p->owner)->postJson($this->url($p, "/suggestions/{$sugg[0]['id']}/accept"))->assertCreated();
        $this->assertSame('suggested', Competitor::where('domain', 'peakmile.com')->value('source'));
        $this->actingAs($p->owner)->deleteJson($this->url($p, "/suggestions/{$sugg[1]['id']}"))->assertOk()->assertJsonPath('suggestions', []);
        // A dismissed or accepted suggestion does not come back on the next refresh.
        app(CompetitorRefreshService::class)->run($p);
        $this->assertSame([], $this->actingAs($p->owner)->getJson($this->url($p, '/data'))->json('suggestions'));
    }

    public function test_no_suggestions_and_no_volumes_without_a_provider(): void
    {
        $p = $this->seeded();
        $cp = $this->actingAs($p->owner)->getJson($this->url($p, '/data'))->json();

        $this->assertSame([], $cp['suggestions']);
        $this->assertNull($cp['competitors'][0]['keywords_found']);
    }

    public function test_export_csv_follows_the_filters_and_neutralises_formulas(): void
    {
        $p = $this->seeded();
        $c = Competitor::where('project_id', $p->id)->first();
        $c->update(['name' => '=HYPERLINK("http://evil")']);
        KeywordGap::create(['project_id' => $p->id, 'keyword' => '=cmd|calc', 'normalized' => '=cmd|calc', 'intent' => 'informational', 'competitors' => [['id' => $c->id, 'position' => 2]], 'score' => 80]);
        KeywordGap::create(['project_id' => $p->id, 'keyword' => 'low one', 'normalized' => 'low one', 'competitors' => [['id' => $c->id, 'position' => 9]], 'score' => 20, 'status' => 'dismissed']);

        $res = $this->actingAs($p->owner)->get($this->url($p, '/export/keyword-gaps'))->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('content-type'));
        $csv = $res->streamedContent();
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringNotContainsString('low one', $csv);                       // dismissed gaps are hidden by the default filter
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringContainsString('low one', $this->actingAs($p->owner)->get($this->url($p, '/export/keyword-gaps?status=all'))->streamedContent());
        $this->assertStringNotContainsString('cmd', $this->actingAs($p->owner)->get($this->url($p, '/export/keyword-gaps?prio=low&status=all'))->streamedContent());

        $content = $this->actingAs($p->owner)->get($this->url($p, '/export/content-gaps'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Suggested title', $content);
        $this->assertStringContainsString('Marathon Training Plan', $content);
        $this->actingAs($p->owner)->get($this->url($p, '/export/nonsense'))->assertNotFound();
        $this->actingAs($p->owner)->get($this->url($p, '/export/content-gaps?prio=urgent'))->assertStatus(302);
    }

    public function test_competitor_text_is_never_trusted(): void
    {
        $p = $this->seeded();
        Competitor::where('project_id', $p->id)->first()->update(['name' => '</script><script>alert(1)</script>', 'note' => '<img src=x onerror=alert(1)>']);

        $html = $this->actingAs($p->owner)->get($this->url($p))->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
    }

    public function test_page_without_competitors_and_without_crawl_states(): void
    {
        $p = $this->newProject();
        $cp = $this->actingAs($p->owner)->get($this->url($p))->assertOk()->viewData('cp');

        $this->assertSame([], $cp['competitors']);
        $this->assertFalse($cp['meta']['has_crawl']);
        $this->assertFalse($cp['meta']['busy']);
    }

    public function test_unverified_project_is_blocked(): void
    {
        $p = $this->createProject(verified: false);

        $this->actingAs($p->owner)->get($this->url($p))->assertForbidden();
        $this->actingAs($p->owner)->postJson($this->url($p), ['domain' => 'x-site.com'])->assertForbidden();
    }

    public function test_weekly_command_queues_projects_with_stale_competitors(): void
    {
        Queue::fake();
        $stale = $this->newProject();
        $this->makeCompetitor($stale, 'stale-rival.com', ['last_crawled_at' => now()->subDays(10), 'crawl_status' => 'completed']);
        $fresh = $this->createProject(attributes: ['domain' => 'fresh-shop.com', 'base_url' => 'https://fresh-shop.com']);
        $this->makeCompetitor($fresh, 'fresh-rival.com', ['last_crawled_at' => now()->subDay(), 'crawl_status' => 'completed']);
        $off = $this->createProject(attributes: ['domain' => 'off-shop.com', 'base_url' => 'https://off-shop.com']);
        $this->makeCompetitor($off, 'off-rival.com', ['status' => 'disabled']);

        $this->artisan('competitors:refresh')->assertSuccessful();

        Queue::assertPushed(CompetitorCrawlJob::class, 1);
        Queue::assertPushed(CompetitorCrawlJob::class, fn ($j) => $j->projectId === $stale->id && $j->competitorId === null);
        $this->artisan('competitors:refresh --force')->assertSuccessful();
        Queue::assertPushed(CompetitorCrawlJob::class, 3);   // stale (again) + fresh; the project with only a switched-off competitor is never queued
    }
}
