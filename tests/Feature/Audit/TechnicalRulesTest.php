<?php

namespace Tests\Feature\Audit;

use App\Enums\IssueSeverity;
use App\Services\Audit\Rules\BlockedByRobotsRule;
use App\Services\Audit\Rules\BrokenInternalLinkRule;
use App\Services\Audit\Rules\CanonicalMissingRule;
use App\Services\Audit\Rules\CanonicalTargetBrokenRule;
use App\Services\Audit\Rules\CanonicalToOtherUrlRule;
use App\Services\Audit\Rules\DeepPageRule;
use App\Services\Audit\Rules\DuplicateUrlParamsRule;
use App\Services\Audit\Rules\Http4xxRule;
use App\Services\Audit\Rules\Http5xxRule;
use App\Services\Audit\Rules\HttpsNotUsedRule;
use App\Services\Audit\Rules\MixedContentRule;
use App\Services\Audit\Rules\NoindexUnexpectedRule;
use App\Services\Audit\Rules\OrphanPageRule;
use App\Services\Audit\Rules\RedirectChainRule;
use App\Services\Audit\Rules\RedirectLoopRule;
use App\Services\Audit\Rules\RobotsTxtMissingRule;
use App\Services\Audit\Rules\SitemapMissingRule;
use App\Services\Audit\Rules\SitemapUrlErrorRule;
use App\Services\Crawler\FakeHttpFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAuditData;
use Tests\TestCase;

/** FR-12: one positive, negative and boundary case per technical rule. */
class TechnicalRulesTest extends TestCase
{
    use BuildsAuditData, RefreshDatabase;

    public function test_http_5xx_flags_server_errors_and_unreachable_pages_only(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/ok', ['status_code' => 200]);
        $this->addPage($crawl, '/e499', ['status_code' => 499]);
        $this->addPage($crawl, '/e500', ['status_code' => 500]);
        $this->addPage($crawl, '/e599', ['status_code' => 599]);
        $this->addPage($crawl, '/timeout', ['status_code' => null, 'fetch_error' => 'timeout']);
        $this->addPage($crawl, '/blocked-by-us', ['status_code' => null, 'fetch_error' => null, 'blocked_by_robots' => true]);
        $this->addPage($crawl, '/loop', ['status_code' => 302, 'fetch_error' => 'redirect_loop']);

        $issues = $this->evaluate(Http5xxRule::class, $crawl);

        $this->assertSame(['/e500', '/e599', '/timeout'], $this->paths($issues, $crawl));
    }

    public function test_http_4xx_boundaries(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/e399', ['status_code' => 399]);
        $this->addPage($crawl, '/e400', ['status_code' => 400]);
        $this->addPage($crawl, '/e404', ['status_code' => 404, 'in_sitemap' => true]);
        $this->addPage($crawl, '/e499', ['status_code' => 499]);
        $this->addPage($crawl, '/e500', ['status_code' => 500]);

        $issues = $this->evaluate(Http4xxRule::class, $crawl);

        $this->assertSame(['/e400', '/e404', '/e499'], $this->paths($issues, $crawl));
        $this->assertTrue(collect($issues)->first(fn ($i) => str_ends_with($i->evidence['url'], '/e404'))->evidence['in_sitemap']);
    }

    public function test_broken_internal_link_lists_the_linking_pages_once_per_target(): void
    {
        $crawl = $this->completedCrawl();
        $a = $this->addPage($crawl, '/a');
        $b = $this->addPage($crawl, '/b');
        $dead = $this->addPage($crawl, '/dead', ['status_code' => 404]);
        $fine = $this->addPage($crawl, '/fine');
        $this->addLink($a, $dead);
        $this->addLink($b, $dead);
        $this->addLink($a, $dead);   // a second link from the same page counts once
        $this->addLink($a, $fine);
        $this->addLink($dead, $dead);   // a page linking to itself is not "a linking page"
        $this->addLink($a, 'https://other.example/x', internal: false);

        $issues = $this->evaluate(BrokenInternalLinkRule::class, $crawl);

        $this->assertCount(1, $issues);
        $this->assertSame($dead->id, $issues[0]->pageId);
        $this->assertSame(2, $issues[0]->evidence['linking_count']);
        $this->assertEqualsCanonicalizing([$a->url, $b->url], array_column($issues[0]->evidence['linking_pages'], 'url'));
    }

    public function test_redirect_chain_needs_at_least_two_hops_and_ignores_loops(): void
    {
        $crawl = $this->completedCrawl();
        $hop = fn (int $n) => array_map(fn ($i) => ['url' => "https://audit-site.test/r$i", 'status' => 301], range(1, $n));
        $this->addPage($crawl, '/one', ['status_code' => 301, 'redirect_path' => $hop(1), 'final_url' => 'https://audit-site.test/end']);
        $this->addPage($crawl, '/two', ['status_code' => 301, 'redirect_path' => $hop(2), 'final_url' => 'https://audit-site.test/end']);
        $this->addPage($crawl, '/three', ['status_code' => 301, 'redirect_path' => $hop(3), 'final_url' => 'https://audit-site.test/end']);
        $this->addPage($crawl, '/loop', ['status_code' => 302, 'redirect_path' => $hop(4), 'fetch_error' => 'redirect_loop']);
        $this->addPage($crawl, '/endless', ['status_code' => 302, 'redirect_path' => $hop(5), 'fetch_error' => 'too_many_redirects']);

        $this->assertSame(['/endless', '/three', '/two'], $this->paths($this->evaluate(RedirectChainRule::class, $crawl), $crawl));
        // the boundary is configurable: with 3 hops needed, a chain of exactly 2 is fine
        $this->assertSame(['/endless', '/three'], $this->paths($this->evaluate(RedirectChainRule::class, $crawl, ['redirect_chain_min_hops' => 3]), $crawl));
    }

    public function test_redirect_loop(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/loop-a', ['status_code' => 302, 'fetch_error' => 'redirect_loop', 'redirect_path' => [['url' => 'https://audit-site.test/loop-b', 'status' => 302]]]);
        $this->addPage($crawl, '/fine', ['status_code' => 200]);

        $issues = $this->evaluate(RedirectLoopRule::class, $crawl);

        $this->assertSame(['/loop-a'], $this->paths($issues, $crawl));
    }

    public function test_noindex_is_high_when_in_sitemap_or_heavily_linked_and_info_otherwise(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/in-sitemap', ['robots_meta' => 'noindex, follow', 'in_sitemap' => true, 'is_indexable' => false]);
        $this->addPage($crawl, '/linked-4', ['robots_meta' => 'noindex', 'inbound_links' => 4]);
        $this->addPage($crawl, '/linked-5', ['robots_meta' => 'noindex', 'inbound_links' => 5]);
        $this->addPage($crawl, '/header', ['x_robots_tag' => 'none', 'in_sitemap' => true]);
        $this->addPage($crawl, '/follow-only', ['robots_meta' => 'nofollow', 'in_sitemap' => true]);
        $this->addPage($crawl, '/error', ['status_code' => 404, 'robots_meta' => 'noindex', 'in_sitemap' => true]);

        $issues = collect($this->evaluate(NoindexUnexpectedRule::class, $crawl))->keyBy(fn ($i) => str_replace('https://audit-site.test', '', $i->evidence['url']));

        $this->assertEqualsCanonicalizing(['/in-sitemap', '/linked-4', '/linked-5', '/header'], $issues->keys()->all());
        $this->assertNull($issues['/in-sitemap']->severity, 'null = the rule default (high)');
        $this->assertSame(IssueSeverity::Info, $issues['/linked-4']->severity);
        $this->assertNull($issues['/linked-5']->severity);
        $this->assertNull($issues['/header']->severity);
    }

    public function test_blocked_by_robots_only_when_in_sitemap_or_linked(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/map', ['blocked_by_robots' => true, 'status_code' => null, 'in_sitemap' => true]);
        $this->addPage($crawl, '/linked', ['blocked_by_robots' => true, 'status_code' => null, 'inbound_links' => 2]);
        $this->addPage($crawl, '/private', ['blocked_by_robots' => true, 'status_code' => null, 'inbound_links' => 0]);
        $this->addPage($crawl, '/open', ['in_sitemap' => true]);

        $this->assertSame(['/linked', '/map'], $this->paths($this->evaluate(BlockedByRobotsRule::class, $crawl), $crawl));
    }

    public function test_canonical_missing_only_for_indexable_html_pages(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/missing', ['canonical_url' => null]);
        $this->addPage($crawl, '/has', ['canonical_url' => 'https://audit-site.test/has']);
        $this->addPage($crawl, '/noindex', ['canonical_url' => null, 'is_indexable' => false]);
        $this->addPage($crawl, '/doc.pdf', ['canonical_url' => null, 'content_type' => 'application/pdf']);
        $this->addPage($crawl, '/gone', ['canonical_url' => null, 'status_code' => 404]);

        $this->assertSame(['/missing'], $this->paths($this->evaluate(CanonicalMissingRule::class, $crawl), $crawl));
    }

    public function test_canonical_to_other_url_needs_own_content_and_a_working_target(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/target', ['canonical_url' => 'https://audit-site.test/target']);
        $this->addPage($crawl, '/dead', ['status_code' => 404]);
        $this->addPage($crawl, '/other', ['canonical_url' => 'https://audit-site.test/target', 'word_count' => 400]);
        $this->addPage($crawl, '/thin', ['canonical_url' => 'https://audit-site.test/target', 'word_count' => 49]);
        $this->addPage($crawl, '/boundary', ['canonical_url' => 'https://audit-site.test/target', 'word_count' => 50]);
        $this->addPage($crawl, '/to-dead', ['canonical_url' => 'https://audit-site.test/dead', 'word_count' => 400]);
        $this->addPage($crawl, '/uncrawled-ok', ['canonical_url' => 'https://audit-site.test/not-crawled', 'word_count' => 400]);
        $this->addPage($crawl, '/uncrawled-bad', ['canonical_url' => 'https://audit-site.test/missing', 'word_count' => 400]);
        app(FakeHttpFetcher::class)->addPage('https://audit-site.test/not-crawled', '<html></html>');

        $this->assertSame(['/boundary', '/other', '/uncrawled-ok'], $this->paths($this->evaluate(CanonicalToOtherUrlRule::class, $crawl), $crawl));
    }

    public function test_canonical_target_broken_uses_crawl_data_and_a_limited_number_of_probes(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/dead', ['status_code' => 404]);
        $this->addPage($crawl, '/live');
        $this->addPage($crawl, '/to-dead', ['canonical_url' => 'https://audit-site.test/dead']);
        $this->addPage($crawl, '/to-live', ['canonical_url' => 'https://audit-site.test/live']);
        $this->addPage($crawl, '/self', ['canonical_url' => 'https://audit-site.test/self']);
        $this->addPage($crawl, '/to-unknown-404', ['canonical_url' => 'https://audit-site.test/unknown']);
        $this->addPage($crawl, '/to-external', ['canonical_url' => 'https://elsewhere.example/page']);

        $issues = $this->evaluate(CanonicalTargetBrokenRule::class, $crawl);

        $this->assertSame(['/to-dead', '/to-unknown-404'], $this->paths($issues, $crawl));
        $this->assertFalse(app(FakeHttpFetcher::class)->wasRequested('https://elsewhere.example/page'), 'external canonical targets are never requested');
        $this->assertTrue(app(FakeHttpFetcher::class)->wasRequested('https://audit-site.test/unknown'));
    }

    public function test_canonical_probes_are_capped(): void
    {
        config(['seo.audit.max_canonical_probes' => 2]);
        $crawl = $this->completedCrawl();
        foreach (range(1, 5) as $i) {
            $this->addPage($crawl, "/p$i", ['canonical_url' => "https://audit-site.test/gone$i"]);
        }

        $issues = $this->evaluate(CanonicalTargetBrokenRule::class, $crawl);

        $this->assertCount(2, $issues);
        $this->assertSame(2, app(FakeHttpFetcher::class)->requestCount());
    }

    public function test_https_not_used_is_a_site_wide_issue(): void
    {
        $http = $this->completedCrawl($this->auditProject(['domain' => 'plain-site.test', 'base_url' => 'http://plain-site.test']));
        $https = $this->completedCrawl($this->auditProject(['domain' => 'secure-site.test', 'base_url' => 'https://secure-site.test']));

        $this->assertCount(1, $this->evaluate(HttpsNotUsedRule::class, $http));
        $this->assertNull($this->evaluate(HttpsNotUsedRule::class, $http)[0]->pageId);
        $this->assertSame([], $this->evaluate(HttpsNotUsedRule::class, $https));
    }

    public function test_mixed_content(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/mixed', ['mixed_content_count' => 2]);
        $this->addPage($crawl, '/clean', ['mixed_content_count' => 0]);

        $issues = $this->evaluate(MixedContentRule::class, $crawl);

        $this->assertSame(['/mixed'], $this->paths($issues, $crawl));
        $this->assertSame(2, $issues[0]->evidence['count']);
    }

    public function test_orphan_page(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/orphan', ['is_orphan' => true, 'in_sitemap' => true]);
        $this->addPage($crawl, '/linked', ['is_orphan' => false]);

        $this->assertSame(['/orphan'], $this->paths($this->evaluate(OrphanPageRule::class, $crawl), $crawl));
    }

    public function test_deep_page_boundary_is_exclusive_and_configurable(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/d4', ['depth' => 4]);
        $this->addPage($crawl, '/d5', ['depth' => 5]);
        $this->addPage($crawl, '/d6-error', ['depth' => 6, 'status_code' => 404]);

        $this->assertSame(['/d5'], $this->paths($this->evaluate(DeepPageRule::class, $crawl), $crawl));
        $this->assertSame(['/d4', '/d5'], $this->paths($this->evaluate(DeepPageRule::class, $crawl, ['deep_page_depth' => 3]), $crawl));
    }

    public function test_sitemap_missing_only_when_a_sitemap_was_looked_for(): void
    {
        $missing = $this->completedCrawl(attributes: ['site_facts' => ['sitemap_checked' => true, 'sitemap_urls' => 0]]);
        $notChecked = $this->completedCrawl(attributes: ['site_facts' => ['sitemap_checked' => false, 'sitemap_urls' => 0]]);
        $found = $this->completedCrawl(attributes: ['site_facts' => ['sitemap_checked' => true, 'sitemap_urls' => 7]]);
        $unknown = $this->completedCrawl(attributes: ['site_facts' => null]);

        $this->assertCount(1, $this->evaluate(SitemapMissingRule::class, $missing));
        $this->assertSame([], $this->evaluate(SitemapMissingRule::class, $notChecked));
        $this->assertSame([], $this->evaluate(SitemapMissingRule::class, $found));
        $this->assertSame([], $this->evaluate(SitemapMissingRule::class, $unknown));
    }

    public function test_sitemap_url_error_for_errors_redirects_and_noindex(): void
    {
        $crawl = $this->completedCrawl();
        $entry = function (string $path, array $attributes, bool $crawled = true) use ($crawl) {
            $page = $this->addPage($crawl, $path, $attributes);
            DB::table('sitemap_entries')->insert(['crawl_id' => $crawl->id, 'url' => $page->url, 'url_hash' => $page->url_hash, 'page_id' => $page->id, 'crawled' => $crawled, 'has_error' => false]);
        };
        $entry('/ok', ['status_code' => 200]);
        $entry('/gone', ['status_code' => 404]);
        $entry('/moved', ['status_code' => 301]);
        $entry('/hidden', ['status_code' => 200, 'robots_meta' => 'noindex']);
        $entry('/failed', ['status_code' => null, 'fetch_error' => 'timeout']);
        $entry('/not-crawled-404', ['status_code' => 404], crawled: false);
        $this->addPage($crawl, '/not-in-sitemap', ['status_code' => 404]);

        $this->assertSame(['/failed', '/gone', '/hidden', '/moved'], $this->paths($this->evaluate(SitemapUrlErrorRule::class, $crawl), $crawl));
    }

    public function test_robots_txt_missing_only_when_robots_answered_not_found(): void
    {
        $this->assertCount(1, $this->evaluate(RobotsTxtMissingRule::class, $this->completedCrawl(attributes: ['site_facts' => ['robots' => 'missing']])));
        foreach (['found', 'unreachable', 'skipped'] as $state) {
            $this->assertSame([], $this->evaluate(RobotsTxtMissingRule::class, $this->completedCrawl(attributes: ['site_facts' => ['robots' => $state]])), $state);
        }
    }

    public function test_duplicate_url_params_from_tracked_links_and_same_content_variants(): void
    {
        $crawl = $this->completedCrawl();
        $home = $this->addPage($crawl, '/');
        $products = $this->addPage($crawl, '/products');
        $clean = $this->addPage($crawl, '/clean');
        $this->addLink($home, $products, tracking: true);
        $this->addLink($home, $products, tracking: true);
        $this->addLink($home, $clean);
        $same = sha1('same body');
        $this->addPage($crawl, '/list', ['content_hash' => $same]);
        $this->addPage($crawl, '/list?sort=asc', ['content_hash' => $same]);
        $this->addPage($crawl, '/other?x=1', ['content_hash' => sha1('different')]);

        $issues = $this->evaluate(DuplicateUrlParamsRule::class, $crawl);

        $this->assertSame(['/list?sort=asc', '/products'], $this->paths($issues, $crawl));
        $this->assertSame(2, collect($issues)->first(fn ($i) => str_ends_with($i->evidence['url'], '/products'))->evidence['link_count']);
    }
}
