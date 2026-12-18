<?php

declare(strict_types=1);

namespace Tests\Feature\Keywords;

use App\Enums\IntegrationStatus;
use App\Enums\Role;
use App\Jobs\Keywords\DetectOpportunitiesJob;
use App\Jobs\Keywords\EnrichKeywordsJob;
use App\Models\AuditLog;
use App\Models\Integration;
use App\Models\Keyword;
use App\Models\Project;
use App\Models\User;
use App\Services\Keywords\Providers\AhrefsProvider;
use App\Services\Keywords\Providers\FakeKeywordDataProvider;
use App\Services\Keywords\Providers\KeywordProviderException;
use App\Services\Keywords\Providers\KeywordProviderManager;
use App\Services\Keywords\Providers\SemrushProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsKeywordData;
use Tests\TestCase;

/** Module 6 pages and JSON endpoints: lists, filters, sorting, CRUD, import, export, provider, authorization, isolation, security. */
class KeywordsHttpTest extends TestCase
{
    use BuildsKeywordData, RefreshDatabase;

    /** Every Module 6 project route (the authorization matrix test requires each one to be listed as covered). */
    public const ROUTE_NAMES = ['keywords.overview.data', 'keywords.list', 'keywords.opportunities', 'keywords.export', 'keywords.export.pdf', 'keywords.store', 'keywords.import', 'keywords.refresh',
        'keywords.provider', 'keywords.provider.disconnect', 'keywords.provider.refresh', 'keywords.show', 'keywords.related', 'keywords.update', 'keywords.destroy'];

    private Project $project;

    private function seeded(): Project
    {
        $this->project = $this->newProject();
        $this->seedOpportunityDataset($this->project);
        $this->runPipeline($this->project);

        return $this->project;
    }

    private function url(string $path = '', ?Project $p = null): string
    {
        return '/projects/'.($p ?? $this->project)->id.'/keywords'.$path;
    }

    private function fake(): FakeKeywordDataProvider
    {
        return app(KeywordProviderManager::class)->fake = new FakeKeywordDataProvider;
    }

    public function test_page_renders_for_every_member_without_sample_data(): void
    {
        $p = $this->seeded();
        foreach ([Role::Owner, Role::SeoManager, Role::Editor, Role::Viewer] as $role) {
            $this->actingAs($this->userWithRole($p, $role))->get($this->url())->assertOk()->assertSee('keywordsModule', false)->assertDontSee('Static preview');
        }
    }

    public function test_page_without_google_or_data_gets_the_not_connected_state(): void
    {
        $p = $this->project = $this->newProject();
        $kw = $this->actingAs($p->owner)->get($this->url())->assertOk()->viewData('kw');
        $this->assertFalse($kw['connected']);
        $this->assertSame(0, $kw['total']);
        $this->actingAs($p->owner)->getJson($this->url('/list'))->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($p->owner)->getJson($this->url('/overview'))->assertOk()->assertJsonPath('kpis.ranking', 0);
        $this->actingAs($p->owner)->getJson($this->url('/opportunities'))->assertOk()->assertJsonPath('total', 0);
    }

    public function test_overview_counts_buckets_and_movers(): void
    {
        $p = $this->seeded();
        $j = $this->actingAs($p->owner)->getJson($this->url('/overview?range=28'))->assertOk()->json();
        $this->assertSame(['ranking' => 6, 'top3' => 1, 'top10' => 2, 'top20' => 4, 'improving' => 0, 'declining' => 0], $j['kpis']);
        $this->assertSame([1, 1, 2, 2], $j['dist']);
        $this->assertCount(28, $j['trend']['labels']);
        $this->assertCount(5, $j['top_opportunities']);
        $this->actingAs($p->owner)->getJson($this->url('/overview?range=5'))->assertStatus(422);
    }

    public function test_overview_movers_follow_position_changes(): void
    {
        $p = $this->seeded();
        Keyword::where('normalized', 'rising kw')->update(['previous_position' => 25.0]);      // improved by 5
        Keyword::where('normalized', 'stable kw')->update(['previous_position' => 38.0]);      // got worse by 2
        $j = $this->actingAs($p->owner)->getJson($this->url('/overview'))->json();
        $this->assertSame('rising kw', $j['movers']['up'][0]['query']);
        $this->assertEquals(5.0, $j['movers']['up'][0]['delta']);
        $this->assertSame('stable kw', $j['movers']['down'][0]['query']);
        $this->assertSame([1, 1], [$j['kpis']['improving'], $j['kpis']['declining']]);
    }

    public function test_list_filters_sort_search_and_pagination(): void
    {
        $p = $this->seeded();
        $get = fn (string $q) => $this->actingAs($p->owner)->getJson($this->url('/list?'.$q))->assertOk()->json();

        $this->assertSame(6, $get('')['total']);
        $this->assertSame(['quick win kw'], array_column($get('q=quick')['rows'], 'query'));
        $this->assertSame(['low ctr kw'], array_column($get('bucket=top3')['rows'], 'query'));
        $this->assertSame(1, $get('bucket=top10')['total']);
        $this->assertSame(2, $get('bucket=beyond')['total']);
        $this->assertSame(0, $get('bucket=none')['total']);
        $this->assertSame(6, $get('trend=stable')['total']);
        $this->assertSame(0, $get('trend=declining')['total']);
        $this->assertSame('low ctr kw', $get('sort=position&dir=asc')['rows'][0]['query']);
        $this->assertSame('stable kw', $get('sort=position&dir=desc')['rows'][0]['query']);
        $this->assertSame(['low ctr kw', 'quick win kw'], array_column($get('sort=score&dir=desc&per=2')['rows'], 'query'));
        $page2 = $get('sort=query&dir=asc&per=4&page=2');
        $this->assertSame(['rising kw', 'stable kw'], array_column($page2['rows'], 'query'));
        $this->assertSame([6, 2, 2], [$page2['total'], $page2['page'], $page2['pages']]);
        $this->assertSame(2, $get('page=99&per=4')['page']);

        $top = $get('sort=score&dir=desc&per=1')['rows'][0];
        $this->assertSame('low_ctr', $top['top']['type']);
        $this->assertNull($top['volume']);   // no provider: not available, never estimated
        $this->assertCount(30, $get('q=quick')['rows'][0]['spark']);   // the last 30 days
    }

    public function test_list_rejects_bad_parameters_and_survives_injection_strings(): void
    {
        $p = $this->seeded();
        foreach (['sort=bogus', 'dir=sideways', 'bucket=x', 'per=1000', 'page=0', 'tracked=maybe'] as $q) {
            $this->actingAs($p->owner)->getJson($this->url('/list?'.$q))->assertStatus(422);
        }
        foreach (["q=' OR 1=1 --", 'q=%25', 'q=_', 'tag=\\"; DROP TABLE keywords;--'] as $q) {
            $this->actingAs($p->owner)->getJson($this->url('/list?'.$q))->assertOk()->assertJsonPath('total', 0);
        }
        $this->assertSame(6, Keyword::count());
    }

    public function test_tag_and_tracking_filters(): void
    {
        $p = $this->seeded();
        Keyword::where('normalized', 'stable kw')->update(['tags' => ['brand', 'q4'], 'is_tracked' => false]);
        $this->actingAs($p->owner)->getJson($this->url('/list?tag=brand'))->assertJsonPath('total', 1);
        $this->actingAs($p->owner)->getJson($this->url('/list?tracked=untracked'))->assertJsonPath('total', 1);
        $this->actingAs($p->owner)->getJson($this->url('/list?tracked=tracked'))->assertJsonPath('total', 5);
        $this->assertContains('brand', $this->actingAs($p->owner)->get($this->url())->viewData('kw')['tags']);
    }

    public function test_opportunities_endpoint_filters_sorts_and_counts(): void
    {
        $p = $this->seeded();
        $all = $this->actingAs($p->owner)->getJson($this->url('/opportunities'))->assertOk()->json();
        $this->assertSame(5, $all['total']);
        $this->assertEqualsCanonicalizing(['quick_win' => 1, 'low_ctr' => 1, 'declining' => 1, 'rising' => 1, 'cannibalization' => 1], $all['counts']);
        $this->assertSame(83 + 123 + 84 + 3 + 4, $all['gain']);
        $this->assertSame('low_ctr', $all['rows'][0]['type']);
        $this->assertSame('quick_win', $this->actingAs($p->owner)->getJson($this->url('/opportunities?type=quick_win'))->json('rows.0.type'));
        $this->assertSame(1, $this->actingAs($p->owner)->getJson($this->url('/opportunities?priority=medium'))->json('total'));
        $this->assertSame('quick_win', $this->actingAs($p->owner)->getJson($this->url('/opportunities?sort=gain&per=1&page=3'))->json('rows.0.type'));   // gains 123, 84, 83, 4, 3
        $this->assertSame(1, $this->actingAs($p->owner)->getJson($this->url('/opportunities?q=cannibal'))->json('total'));
    }

    public function test_detail_has_history_urls_related_and_opportunities(): void
    {
        $p = $this->seeded();
        $k = Keyword::where('normalized', 'cannibal kw')->first();
        $j = $this->actingAs($p->owner)->getJson($this->url('/'.$k->id))->assertOk()->json();
        $this->assertCount(90, $j['series']['dates']);
        $this->assertSame(30.5, $j['position']);
        $this->assertCount(2, $j['urls']);
        $this->assertSame('cannibalization', $j['opportunities'][0]['type']);
        $this->assertNotNull($j['series']['positions'][89]);
        $this->assertNull($j['series']['positions'][0]);   // before the imported data: a gap, not an invented value
    }

    public function test_viewer_and_editor_are_read_only_manager_and_owner_can_manage(): void
    {
        $p = $this->seeded();
        $k = Keyword::first();
        foreach ([Role::Viewer, Role::Editor] as $role) {
            $u = $this->userWithRole($p, $role);
            $this->actingAs($u)->postJson($this->url(), ['keyword' => 'x y'])->assertForbidden();
            $this->actingAs($u)->patchJson($this->url('/'.$k->id), ['tracked' => false])->assertForbidden();
            $this->actingAs($u)->deleteJson($this->url('/'.$k->id))->assertForbidden();
            $this->actingAs($u)->postJson($this->url('/import'), ['text' => 'a b'])->assertForbidden();
            $this->actingAs($u)->postJson($this->url('/refresh'))->assertForbidden();
            $this->actingAs($u)->postJson($this->url('/provider'), ['provider' => 'semrush', 'api_key' => '12345678'])->assertForbidden();
            $this->actingAs($u)->getJson($this->url('/list'))->assertOk();
        }
        $m = $this->userWithRole($p, Role::SeoManager);
        $this->actingAs($m)->postJson($this->url(), ['keyword' => 'manager kw'])->assertCreated();
        $this->actingAs($m)->postJson($this->url('/provider'), ['provider' => 'semrush', 'api_key' => '12345678'])->assertForbidden();   // owner only
        $this->actingAs($p->owner)->postJson($this->url(), ['keyword' => 'owner kw'])->assertCreated();
    }

    public function test_non_members_and_guests_are_refused_and_other_projects_are_isolated(): void
    {
        $p = $this->seeded();
        $other = $this->createProject(attributes: ['domain' => 'other-shop.com', 'base_url' => 'https://other-shop.com']);
        $this->seedQuery($other, 'secret other kw', 'https://other-shop.com/', 1, 20, 3.0);
        $this->runPipeline($other);
        $foreign = Keyword::where('project_id', $other->id)->first();

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->getJson($this->url('/list'))->assertNotFound();
        $this->actingAs($stranger)->postJson($this->url(), ['keyword' => 'a b'])->assertNotFound();

        $this->actingAs($p->owner)->getJson($this->url('/'.$foreign->id))->assertNotFound();
        $this->actingAs($p->owner)->patchJson($this->url('/'.$foreign->id), ['tracked' => false])->assertNotFound();
        $this->actingAs($p->owner)->deleteJson($this->url('/'.$foreign->id))->assertNotFound();
        $this->assertTrue(Keyword::whereKey($foreign->id)->exists());
        $this->assertStringNotContainsString('secret other kw', json_encode($this->actingAs($p->owner)->getJson($this->url('/list'))->json()));
        $this->assertStringNotContainsString('secret other kw', json_encode($this->actingAs($p->owner)->getJson($this->url('/opportunities'))->json()));

        auth()->logout();
        $this->getJson($this->url('/list'))->assertUnauthorized();
    }

    public function test_unverified_project_cannot_use_keywords(): void
    {
        $p = $this->createProject(verified: false);
        $this->actingAs($p->owner)->getJson($this->url('/list', $p))->assertStatus(403);
    }

    public function test_add_keyword_validation_duplicates_unicode_and_audit(): void
    {
        $p = $this->seeded();
        $a = $this->actingAs($p->owner);
        $a->postJson($this->url(), ['keyword' => '  '])->assertStatus(422)->assertJsonValidationErrors('keyword');
        $a->postJson($this->url(), ['keyword' => str_repeat('a', 256)])->assertStatus(422);
        $a->postJson($this->url(), ['keyword' => 'ok kw', 'url' => 'javascript:alert(1)'])->assertStatus(422)->assertJsonValidationErrors('url');
        $a->postJson($this->url(), ['keyword' => 'ok kw', 'tags' => array_fill(0, 11, 't')])->assertStatus(422);
        $a->postJson($this->url(), ['keyword' => 'QUICK   WIN kw'])->assertStatus(422)->assertJsonValidationErrors('keyword');

        $r = $a->postJson($this->url(), ['keyword' => '  Örtliche  Laufschuhe 👟 ', 'url' => 'https://example-shop.com/x', 'tags' => ['Sale', 'sale', ' New '], 'tracked' => false])->assertCreated()->json();
        $this->assertSame('Örtliche Laufschuhe 👟', $r['query']);
        $this->assertSame(['sale', 'new'], $r['tags']);
        $this->assertFalse($r['tracked']);
        $this->assertSame('manual', $r['source']);
        $this->assertSame(1, AuditLog::where('event', 'keyword.added')->count());
        $a->postJson($this->url(), ['keyword' => 'örtliche laufschuhe 👟'])->assertStatus(422);
    }

    public function test_new_manual_keyword_gets_its_figures_from_imported_data(): void
    {
        $p = $this->seeded();
        $r = $this->actingAs($p->owner)->postJson($this->url(), ['keyword' => 'tiny kw'])->assertCreated()->json();
        $this->assertSame(28, $r['impressions']);   // from the 28 imported "tiny kw" rows
        $this->assertCount(28, array_filter($r['series']['positions'], fn ($v) => $v !== null));
    }

    public function test_update_intent_tracking_tags_and_audit(): void
    {
        $p = $this->seeded();
        $k = Keyword::where('normalized', 'quick win kw')->first();
        $a = $this->actingAs($p->owner);
        $this->assertNull($k->intent);

        $this->assertSame('transactional', $a->patchJson($this->url('/'.$k->id), ['intent' => 'transactional'])->assertOk()->json('intent'));
        $this->assertTrue($k->refresh()->intent_manual);
        $a->patchJson($this->url('/'.$k->id), ['intent' => ''])->assertOk();
        $this->assertFalse($k->refresh()->intent_manual);
        $a->patchJson($this->url('/'.$k->id), ['intent' => 'shopping'])->assertStatus(422);

        $a->patchJson($this->url('/'.$k->id), ['tracked' => false])->assertOk();
        $this->assertFalse($k->refresh()->is_tracked);
        $a->patchJson($this->url('/'.$k->id), ['tracked' => true])->assertOk();
        $this->assertGreaterThan(0, DB::table('keyword_rankings')->where('keyword_id', $k->id)->count());

        $a->patchJson($this->url('/'.$k->id), ['tags' => ['<b>x</b>', 'a', 'a'], 'url' => 'https://example-shop.com/target'])->assertOk();
        $this->assertSame(['<b>x</b>', 'a'], $k->refresh()->tags);
        $this->assertSame('https://example-shop.com/target', $k->target_url);
        $this->assertSame(5, AuditLog::where('event', 'keyword.updated')->count());
    }

    public function test_delete_removes_rankings_and_opportunities_and_is_audited(): void
    {
        $p = $this->seeded();
        $k = Keyword::where('normalized', 'declining kw')->first();
        $this->actingAs($p->owner)->deleteJson($this->url('/'.$k->id))->assertOk();
        $this->assertSame(0, DB::table('keyword_rankings')->where('keyword_id', $k->id)->count());
        $this->assertSame(0, DB::table('opportunities')->where('keyword_id', $k->id)->count());
        $this->assertSame(1, AuditLog::where('event', 'keyword.deleted')->count());
        $this->actingAs($p->owner)->getJson($this->url('/'.$k->id))->assertNotFound();
    }

    public function test_import_preview_confirm_merge_and_limits(): void
    {
        $p = $this->seeded();
        $a = $this->actingAs($p->owner);
        $csv = "keyword,url,tags\nnew one,https://example-shop.com/n1,a;b\nQuick Win KW,https://example-shop.com/z,imp\nnew one,,dup\nbroken,notaurl\n";

        $preview = $a->postJson($this->url('/import'), ['text' => $csv])->assertOk()->json();
        $this->assertSame([false, 1, 1, 1, 1], [$preview['imported'], $preview['new'], $preview['existing'], $preview['duplicates'], $preview['invalid']]);
        $this->assertSame(6, Keyword::count());   // nothing written by the preview

        $done = $a->postJson($this->url('/import'), ['text' => $csv, 'confirm' => 1])->assertOk()->json();
        $this->assertSame([1, 1], [$done['created'], $done['merged']]);
        $this->assertSame(7, Keyword::count());
        $this->assertSame('import', Keyword::where('normalized', 'new one')->value('source'));
        $merged = Keyword::where('normalized', 'quick win kw')->first();
        $this->assertSame('https://example-shop.com/z', $merged->target_url);
        $this->assertSame(['imp'], $merged->tags);
        $this->assertSame(1, AuditLog::where('event', 'keyword.imported')->count());

        $file = UploadedFile::fake()->createWithContent('k.csv', "alpha beta\ngamma delta\n");
        $a->post($this->url('/import'), ['file' => $file, 'confirm' => 1], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('created', 2);
        $a->postJson($this->url('/import'), ['text' => ''])->assertStatus(422);
        $a->post($this->url('/import'), ['file' => UploadedFile::fake()->create('x.exe', 1)], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_import_of_1000_rows_works_and_1001_is_refused(): void
    {
        $p = $this->seeded();
        $rows = fn (int $n) => implode("\n", array_map(fn ($i) => "bulk keyword {$i}", range(1, $n)));
        $this->actingAs($p->owner)->postJson($this->url('/import'), ['text' => $rows(1000), 'confirm' => 1])->assertOk()->assertJsonPath('created', 1000);
        $this->assertSame(1006, Keyword::count());
        $this->actingAs($p->owner)->postJson($this->url('/import'), ['text' => $rows(1001), 'confirm' => 1])->assertStatus(422);
        $this->assertSame(1006, Keyword::count());
    }

    public function test_export_csv_respects_filters_and_neutralises_formulas(): void
    {
        $p = $this->seeded();
        Keyword::create(['project_id' => $p->id, 'keyword' => '=HYPERLINK("http://evil")', 'normalized' => '=hyperlink("http://evil")', 'source' => 'manual']);
        $body = $this->actingAs($p->owner)->get($this->url('/export?sort=query&dir=asc'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString("'=HYPERLINK", $body);
        $this->assertStringNotContainsString(',=HYPERLINK', $body);
        $this->assertStringContainsString('quick win kw', $body);
        $this->assertCount(8, explode("\r\n", trim($body)));   // header + 7 keywords

        $filtered = $this->actingAs($p->owner)->get($this->url('/export?q=rising'))->streamedContent();
        $this->assertStringContainsString('rising kw', $filtered);
        $this->assertStringNotContainsString('quick win kw', $filtered);
        $this->actingAs($this->userWithRole($p, Role::Viewer))->get($this->url('/export'))->assertOk();
    }

    public function test_export_pdf_downloads_for_every_member_and_rejects_bad_input(): void
    {
        $p = $this->seeded();
        $res = $this->actingAs($p->owner)->get($this->url('/export/pdf?q=rising&sort=query&dir=asc'))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', (string) $res->getContent());
        $this->assertStringContainsString('.pdf', (string) $res->headers->get('content-disposition'));
        $this->actingAs($this->userWithRole($p, Role::Viewer))->get($this->url('/export/pdf'))->assertOk();
        $this->actingAs($p->owner)->get($this->url('/export/pdf?sort=nope'))->assertSessionHasErrors('sort');
    }

    public function test_keyword_text_is_escaped_in_the_page(): void
    {
        $p = $this->seeded();
        $this->actingAs($p->owner)->postJson($this->url(), ['keyword' => '<script>alert(1)</script>', 'tags' => ['<img src=x onerror=alert(1)>']])->assertCreated();
        $html = $this->actingAs($p->owner)->get($this->url())->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_provider_connect_stores_the_key_encrypted_and_enriches_keywords(): void
    {
        $p = $this->seeded();
        $fake = $this->fake();
        $fake->metrics = ['quick win kw' => ['volume' => 4_000_000_000, 'difficulty' => 55], 'low ctr kw' => ['volume' => 90, 'difficulty' => null]];

        $resp = $this->actingAs($p->owner)->postJson($this->url('/provider'), ['provider' => 'semrush', 'api_key' => 'SECRET-KEY-123456'])->assertOk()->assertJsonPath('connected', true);
        $this->assertStringNotContainsString('SECRET-KEY-123456', $resp->getContent());
        $raw = DB::table('integrations')->where('project_id', $p->id)->where('provider', 'semrush')->first();
        $this->assertStringNotContainsString('SECRET-KEY-123456', (string) $raw->credentials);
        $this->assertSame('SECRET-KEY-123456', Integration::find($raw->id)->credentials['api_key']);

        $k = Keyword::where('normalized', 'quick win kw')->first();
        $this->assertSame(4_000_000_000, $k->volume);
        $this->assertSame(55, $k->difficulty);
        $this->assertSame(90, Keyword::where('normalized', 'low ctr kw')->value('volume'));
        $this->assertNull(Keyword::where('normalized', 'low ctr kw')->value('difficulty'));
        $this->assertNull(Keyword::where('normalized', 'stable kw')->value('volume'));    // the provider has no data: still "not available"
        $this->assertNotNull(Keyword::where('normalized', 'stable kw')->value('provider_checked_at'));

        $response = $this->actingAs($p->owner)->get($this->url());
        $this->assertStringNotContainsString('SECRET-KEY', $response->getContent());
        $this->assertTrue($response->viewData('kw')['provider']['connected']);
        $this->assertSame(4_000_000_000, $this->actingAs($p->owner)->getJson($this->url('/list?sort=volume&dir=desc&per=1'))->json('rows.0.volume'));
        $this->assertSame(1, AuditLog::where('event', 'keyword_provider.connected')->count());
        $this->assertStringNotContainsString('SECRET-KEY', json_encode(AuditLog::all()->toArray()));
    }

    public function test_provider_errors_are_handled_and_disconnect_removes_the_figures(): void
    {
        $p = $this->seeded();
        $fake = $this->fake();
        $fake->fail = 'auth';
        $this->actingAs($p->owner)->postJson($this->url('/provider'), ['provider' => 'ahrefs', 'api_key' => 'badbadbad1'])->assertStatus(422)->assertJsonValidationErrors('api_key');
        $this->assertSame(0, Integration::where('provider', 'ahrefs')->count());
        $this->actingAs($p->owner)->postJson($this->url('/provider'), ['provider' => 'nope', 'api_key' => 'badbadbad1'])->assertStatus(422);

        $fake->fail = null;
        $fake->metrics = ['quick win kw' => ['volume' => 10, 'difficulty' => 5]];
        $this->actingAs($p->owner)->postJson($this->url('/provider'), ['provider' => 'ahrefs', 'api_key' => 'goodgood12'])->assertOk();
        $this->assertSame(10, Keyword::where('normalized', 'quick win kw')->value('volume'));

        // quota during a later refresh: the error is recorded, existing figures stay
        Keyword::query()->update(['provider_checked_at' => null]);
        $fake->fail = 'quota';
        $this->actingAs($p->owner)->postJson($this->url('/provider/refresh'))->assertOk();
        $this->assertStringContainsString('fake provider failed', (string) Integration::where('provider', 'ahrefs')->value('last_error'));
        $this->assertSame(10, Keyword::where('normalized', 'quick win kw')->value('volume'));

        // a rejected key later: the connection is marked as error
        Keyword::query()->update(['provider_checked_at' => null]);
        $fake->fail = 'auth';
        $this->actingAs($p->owner)->postJson($this->url('/provider/refresh'))->assertOk();
        $this->assertSame(IntegrationStatus::Error, Integration::where('provider', 'ahrefs')->first()->status);

        $this->actingAs($p->owner)->deleteJson($this->url('/provider'))->assertOk()->assertJsonPath('connected', false);
        $this->assertNull(Keyword::where('normalized', 'quick win kw')->value('volume'));
        $this->assertSame(1, AuditLog::where('event', 'keyword_provider.disconnected')->count());
        $this->actingAs($p->owner)->postJson($this->url('/provider/refresh'))->assertStatus(422);
    }

    public function test_provider_related_keywords_only_with_a_connection(): void
    {
        $p = $this->seeded();
        $k = Keyword::where('normalized', 'quick win kw')->first();
        $this->actingAs($p->owner)->getJson($this->url("/{$k->id}/related"))->assertOk()->assertJsonPath('available', false);

        $fake = $this->fake();
        $fake->related = [['keyword' => 'related one', 'volume' => 5, 'difficulty' => 3]];
        $this->actingAs($p->owner)->postJson($this->url('/provider'), ['provider' => 'semrush', 'api_key' => 'abcdefgh12'])->assertOk();
        $this->actingAs($p->owner)->getJson($this->url("/{$k->id}/related"))->assertOk()->assertJsonPath('items.0.keyword', 'related one');
    }

    public function test_real_semrush_and_ahrefs_clients_parse_responses_and_map_failures(): void
    {
        Http::fake([
            'api.semrush.com/*' => Http::sequence()->push("Keyword;Search Volume;Keyword Difficulty Index\nrunning shoes;12100;61\nfoo;n/a;\n")->push('ERROR 132 :: API UNITS BALANCE IS ZERO')->push('ERROR 120 :: WRONG KEY - ID PAIR')->push('ERROR 50 :: NOTHING FOUND')->push('boom', 500),
            'api.ahrefs.com/*' => Http::sequence()->push(['keywords' => [['keyword' => 'Running Shoes', 'volume' => 900, 'difficulty' => 33.6]]])->push([], 401)->push([], 429),
        ]);
        $s = new SemrushProvider('k');
        $this->assertSame(['running shoes' => ['volume' => 12100, 'difficulty' => 61], 'foo' => ['volume' => null, 'difficulty' => null]], $s->metrics(['running shoes', 'foo'], 'us'));
        $kinds = [];
        foreach (range(1, 2) as $_) {
            try {
                $s->metrics(['x'], 'us');
            } catch (KeywordProviderException $e) {
                $kinds[] = $e->kind;
                $this->assertStringNotContainsString('WRONG KEY', $e->getMessage());
            }
        }
        $this->assertSame(['quota', 'auth'], $kinds);
        $this->assertSame([], $s->metrics(['x'], 'us'));   // "nothing found" is an empty answer, not an error
        try {
            $s->metrics(['x'], 'us');
            $this->fail('a 500 must raise');
        } catch (KeywordProviderException $e) {
            $this->assertSame('unavailable', $e->kind);
        }

        $a = new AhrefsProvider('k');
        $this->assertSame(['running shoes' => ['volume' => 900, 'difficulty' => 34]], $a->metrics(['running shoes'], 'us'));
        foreach (['auth', 'quota'] as $kind) {
            try {
                $a->metrics(['x'], 'us');
                $this->fail('expected failure');
            } catch (KeywordProviderException $e) {
                $this->assertSame($kind, $e->kind);
            }
        }
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ahrefs') && $r->hasHeader('Authorization', 'Bearer k'));
    }

    public function test_refresh_endpoint_and_enrich_job_use_the_sync_queue(): void
    {
        $p = $this->seeded();
        Bus::fake();
        $this->actingAs($p->owner)->postJson($this->url('/refresh'))->assertOk();
        Bus::assertDispatched(DetectOpportunitiesJob::class, fn ($j) => $j->queue === 'sync' && $j->backoff() === [60, 300]);
        $this->assertSame('sync', (new EnrichKeywordsJob($p->id))->queue);
    }

    public function test_list_uses_a_bounded_number_of_queries_with_thousands_of_keywords(): void
    {
        $p = $this->seeded();
        $rows = [];
        for ($i = 0; $i < 5000; $i++) {
            $rows[] = ['project_id' => $p->id, 'keyword' => "bulk {$i}", 'normalized' => "bulk {$i}", 'source' => 'import', 'is_tracked' => 1, 'tags' => '[]', 'created_at' => now(), 'updated_at' => now(), 'current_clicks' => $i];
        }
        foreach (array_chunk($rows, 1000) as $c) {
            DB::table('keywords')->insert($c);
        }
        DB::enableQueryLog();
        $j = $this->actingAs($p->owner)->getJson($this->url('/list?per=50&sort=clicks'))->assertOk()->json();
        $queries = count(DB::getQueryLog());
        $this->assertSame(5006, $j['total']);
        $this->assertCount(50, $j['rows']);
        $this->assertLessThan(14, $queries);
    }
}
