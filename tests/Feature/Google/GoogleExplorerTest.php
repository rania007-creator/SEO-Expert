<?php

namespace Tests\Feature\Google;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAuditData;
use Tests\Concerns\BuildsGoogleData;
use Tests\TestCase;

/** M5.8 / M5.9: server-side aggregation compared with hand-computed sums, compare-period maths, tables, export, crawl join. */
class GoogleExplorerTest extends TestCase
{
    use BuildsAuditData, BuildsGoogleData, RefreshDatabase;

    private function seedFixture()
    {
        $integration = $this->connectedIntegration();
        $p = $integration->project;
        $a = 'https://example-shop.com/a';
        $b = 'https://example-shop.com/b';
        $this->insertSearch($p, [
            // current period: day(6) .. day(0)
            ['date' => $this->day(6), 'query' => 'shoes', 'page' => $a, 'clicks' => 10, 'impressions' => 100, 'position' => 2.0],
            ['date' => $this->day(5), 'query' => 'shoes', 'page' => $a, 'clicks' => 20, 'impressions' => 200, 'position' => 4.0],
            ['date' => $this->day(5), 'query' => 'boots', 'page' => $b, 'clicks' => 5, 'impressions' => 300, 'position' => 10.0, 'device' => 'desktop', 'country' => 'gbr'],
            ['date' => $this->day(0), 'query' => 'Shoes', 'page' => $a, 'clicks' => 0, 'impressions' => 50, 'position' => 6.0],
            // previous period: day(13) .. day(7)
            ['date' => $this->day(10), 'query' => 'shoes', 'page' => $a, 'clicks' => 8, 'impressions' => 80, 'position' => 3.0],
            ['date' => $this->day(8), 'query' => 'boots', 'page' => $b, 'clicks' => 2, 'impressions' => 200, 'position' => 12.0],
            ['date' => $this->day(13), 'query' => 'old', 'page' => 'https://example-shop.com/c', 'clicks' => 1, 'impressions' => 10, 'position' => 1.0],
            // search appearance rows never count in the totals
            ['date' => $this->day(5), 'query' => '', 'page' => '', 'clicks' => 99, 'impressions' => 999, 'position' => 1.0, 'appearance' => 'FAQ rich results'],
        ]);

        return $integration;
    }

    private function params(array $extra = []): array
    {
        return $extra + ['from' => $this->day(6), 'to' => $this->day(0), 'compare' => 1];
    }

    public function test_kpis_and_daily_series_match_hand_computed_sums(): void
    {
        $p = $this->seedFixture()->project;

        $json = $this->actingAs($p->owner)->getJson(route('google.data', [$p] + $this->params()))->assertOk()->json();

        $t = $json['current']['totals'];
        $this->assertSame(35, $t['clicks']);
        $this->assertSame(650, $t['impressions']);
        $this->assertEqualsWithDelta(35 / 650, $t['ctr'], 1e-9);
        $this->assertEqualsWithDelta(6.62, $t['position'], 0.01);      // (2*100 + 4*200 + 10*300 + 6*50) / 650
        $this->assertCount(3, $json['current']['daily']);              // d6, d5, d0 have data
        $this->assertSame(['date' => $this->day(5), 'clicks' => 25, 'impressions' => 500, 'position' => 7.6], $json['current']['daily'][1]);
    }

    public function test_the_previous_period_has_the_same_length_and_is_summed_correctly(): void
    {
        $p = $this->seedFixture()->project;

        $json = $this->actingAs($p->owner)->getJson(route('google.data', [$p] + $this->params()))->json();

        $this->assertSame($this->day(13), $json['previous']['from']);
        $this->assertSame($this->day(7), $json['previous']['to']);
        $this->assertSame(11, $json['previous']['totals']['clicks']);
        $this->assertSame(290, $json['previous']['totals']['impressions']);
    }

    public function test_compare_can_be_switched_off_and_is_omitted_without_earlier_data(): void
    {
        $p = $this->seedFixture()->project;
        $this->assertNull($this->actingAs($p->owner)->getJson(route('google.data', [$p] + $this->params(['compare' => 0])))->json('previous'));
        // A range whose previous period starts before the first imported day cannot be compared.
        $this->assertNull($this->actingAs($p->owner)->getJson(route('google.data', [$p, 'from' => $this->day(13), 'to' => $this->day(7), 'compare' => 1]))->json('previous'));
    }

    public function test_query_table_is_sorted_with_the_previous_period_delta(): void
    {
        $p = $this->seedFixture()->project;

        $json = $this->actingAs($p->owner)->getJson(route('google.rows', [$p] + $this->params(['dim' => 'queries'])))->assertOk()->json();

        $this->assertSame(2, $json['total']);
        [$shoes, $boots] = $json['rows'];
        $this->assertSame('shoes', $shoes['label']);                   // "Shoes" and "shoes" are one query
        $this->assertSame(30, $shoes['clicks']);
        $this->assertSame(350, $shoes['impressions']);
        $this->assertSame(3.7, $shoes['position']);                    // (2*100 + 4*200 + 6*50) / 350
        $this->assertSame(8, $shoes['prev_clicks']);
        $this->assertEquals(275.0, $shoes['delta']);                     // (30 - 8) / 8
        $this->assertEquals(150.0, $boots['delta']);                     // (5 - 2) / 2
    }

    public function test_sorting_filtering_and_paging_run_on_the_server(): void
    {
        $p = $this->seedFixture()->project;
        $url = fn (array $x) => route('google.rows', [$p] + $this->params(['dim' => 'queries']) + $x);

        $asc = $this->actingAs($p->owner)->getJson($url(['sort' => 'position', 'dir' => 'desc']))->json('rows');
        $this->assertSame(['boots', 'shoes'], array_column($asc, 'label'));
        $this->assertSame(['boots'], array_column($this->actingAs($p->owner)->getJson($url(['q' => 'BOO']))->json('rows'), 'label'));
        $this->assertSame([], $this->actingAs($p->owner)->getJson($url(['q' => '%']))->json('rows'));   // LIKE wildcards are literal
        $paged = $this->actingAs($p->owner)->getJson($url(['per' => 1, 'page' => 2]))->json();
        $this->assertSame(['boots'], array_column($paged['rows'], 'label'));
        $this->assertSame(2, $paged['pages']);
    }

    public function test_pages_countries_devices_and_appearance_tables(): void
    {
        $p = $this->seedFixture()->project;
        $get = fn (string $dim) => $this->actingAs($p->owner)->getJson(route('google.rows', [$p] + $this->params(['dim' => $dim])))->assertOk()->json('rows');

        $this->assertSame(['https://example-shop.com/a', 'https://example-shop.com/b'], array_column($get('pages'), 'label'));
        $countries = $get('countries');
        $this->assertSame(['United States', 'United Kingdom'], array_column($countries, 'label'));
        $this->assertSame(['mobile', 'desktop'], array_column($get('devices'), 'label'));
        $appearance = $get('appearance');
        $this->assertSame([['FAQ rich results', 99, 999]], array_map(fn ($r) => [$r['label'], $r['clicks'], $r['impressions']], $appearance));
    }

    public function test_invalid_requests_are_rejected(): void
    {
        $p = $this->seedFixture()->project;
        $owner = $this->actingAs($p->owner);

        $owner->getJson(route('google.rows', [$p] + $this->params(['dim' => 'secrets'])))->assertStatus(422);
        $owner->getJson(route('google.rows', [$p] + $this->params(['dim' => 'queries', 'sort' => 'DROP TABLE'])))->assertStatus(422);
        $owner->getJson(route('google.data', [$p, 'from' => 'x', 'to' => 'y']))->assertStatus(422);
        $owner->getJson(route('google.data', [$p, 'from' => $this->day(0), 'to' => $this->day(5)]))->assertStatus(422);     // end before start
        $owner->getJson(route('google.data', [$p, 'from' => '2000-01-01', 'to' => '2026-01-01']))->assertStatus(422);        // absurd length
    }

    public function test_another_projects_data_is_never_included_and_non_members_get_404(): void
    {
        $mine = $this->seedFixture()->project;
        $other = $this->createProject(attributes: ['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        $this->insertSearch($other, [['date' => $this->day(3), 'query' => 'secret query', 'page' => 'https://other-site.test/', 'clicks' => 500, 'impressions' => 5000, 'position' => 1]]);

        $json = $this->actingAs($mine->owner)->getJson(route('google.data', [$mine] + $this->params()))->json();
        $this->assertSame(35, $json['current']['totals']['clicks']);
        $this->assertNotContains('secret query', array_column($this->actingAs($mine->owner)->getJson(route('google.rows', [$mine] + $this->params(['dim' => 'queries'])))->json('rows'), 'label'));

        $this->actingAs($mine->owner)->getJson(route('google.data', [$other] + $this->params()))->assertNotFound();
    }

    public function test_every_role_can_read_but_the_export_is_a_safe_csv(): void
    {
        $p = $this->seedFixture()->project;
        $this->insertSearch($p, [['date' => $this->day(1), 'query' => '=HYPERLINK("x")', 'page' => 'https://example-shop.com/a', 'clicks' => 1, 'impressions' => 5, 'position' => 2]]);

        foreach ([Role::Viewer, Role::Editor, Role::SeoManager] as $role) {
            $this->actingAs($this->userWithRole($p, $role))->getJson(route('google.data', [$p] + $this->params()))->assertOk();
        }
        $response = $this->actingAs($p->owner)->get(route('google.export', [$p] + $this->params(['dim' => 'queries'])))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Query,Clicks,Impressions,CTR,Position', $csv);
        $this->assertStringContainsString("shoes,30,350,8.57%,3.7\r\n", $csv);
        $this->assertStringContainsString("\"'=hyperlink", $csv);          // formula injection neutralised
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
    }

    public function test_pages_with_impressions_and_crawl_problems_are_listed(): void
    {
        $p = $this->seedFixture()->project;
        $crawl = $this->completedCrawl($p);
        $this->addPage($crawl, '/a', ['is_indexable' => false, 'robots_meta' => 'noindex']);
        $this->addPage($crawl, '/b', ['is_orphan' => true]);
        $this->addPage($crawl, '/c', ['status_code' => 404]);

        $join = $this->actingAs($p->owner)->get(route('google.index', $p))->assertOk()->viewData('google')['crawl_join'];

        $byUrl = collect($join)->keyBy('url');
        $this->assertSame('danger', $byUrl['https://example-shop.com/a']['tone']);
        $this->assertStringContainsString('Not indexable', $byUrl['https://example-shop.com/a']['problem']);
        $this->assertStringContainsString('Orphan', $byUrl['https://example-shop.com/b']['problem']);
        $this->assertStringContainsString('Broken page (404)', $byUrl['https://example-shop.com/c']['problem']);
    }

    public function test_the_pages_report_links_to_the_crawl_page_detail(): void
    {
        $p = $this->seedFixture()->project;
        $crawl = $this->completedCrawl($p);
        $page = $this->addPage($crawl, '/a');

        $rows = $this->actingAs($p->owner)->getJson(route('google.rows', [$p] + $this->params(['dim' => 'pages'])))->json('rows');

        $this->assertTrue($rows[0]['crawled']);
        $this->assertSame(route('crawls.pages.show', [$p, $crawl, $page]), $rows[0]['detail_url']);
        $this->assertFalse($rows[1]['crawled']);
    }

    public function test_the_crawl_page_detail_shows_its_search_metrics(): void
    {
        $p = $this->seedFixture()->project;
        $crawl = $this->completedCrawl($p);
        $page = $this->addPage($crawl, '/a');
        $other = $this->addPage($crawl, '/never-shown');

        $this->actingAs($p->owner)->get(route('crawls.pages.show', [$p, $crawl, $page]))->assertOk()->assertSee('Search Performance')->assertSee('Top queries')->assertSee('shoes');
        $this->actingAs($p->owner)->get(route('crawls.pages.show', [$p, $crawl, $other]))->assertOk()->assertDontSee('Search Performance');
    }
}
