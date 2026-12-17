<?php

declare(strict_types=1);

namespace Tests\Feature\Competitors;

use App\Models\Competitor;
use App\Models\CompetitorPage;
use App\Models\Project;
use App\Services\Competitors\CompetitorCrawler;
use App\Services\Competitors\CompetitorRefreshService;
use App\Services\Crawler\FetchResult;
use App\Support\FakeSleeper;
use App\Support\Sleeper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsCompetitorData;
use Tests\TestCase;

/** M7.3: the polite competitor crawler (robots.txt, limits, delay, SSRF, redirects, failures, no bodies stored). */
class CompetitorCrawlerTest extends TestCase
{
    use BuildsCompetitorData, RefreshDatabase;

    private function crawlSite(string $domain, ?Project $project = null): Competitor
    {
        $project ??= $this->newProject();
        $c = $this->makeCompetitor($project, $domain);
        app(CompetitorCrawler::class)->crawl($c);

        return $c->refresh();
    }

    public function test_reads_pages_and_stores_only_light_data(): void
    {
        $this->serveCompetitorSites($this->fake());
        $c = $this->crawlSite('alpha-trail.com');

        $this->assertSame('completed', $c->crawl_status);
        $this->assertSame(4, $c->pages_found);
        $this->assertNotNull($c->last_crawled_at);
        $this->assertNotEmpty($c->topics);

        $page = CompetitorPage::where('competitor_id', $c->id)->where('url', 'like', '%/grip')->firstOrFail();
        $this->assertSame('Trail Shoe Grip Explained | AlphaTrail', $page->title);
        $this->assertContains('Lug depth by terrain', array_column($page->headings, 'text'));
        $this->assertLessThanOrEqual(500, mb_strlen($page->summary));
        $this->assertGreaterThan(60, $page->word_count);
        $this->assertArrayHasKey('grip', $page->topics);
        // The page body is never stored: no column holds more than the 500 character summary.
        $this->assertFalse(Schema::hasColumn('competitor_pages', 'body'));
        $this->assertFalse(Schema::hasColumn('competitor_pages', 'html'));
    }

    public function test_waits_at_least_a_second_between_requests(): void
    {
        $this->serveCompetitorSites($this->fake());
        $sleeper = app(Sleeper::class);
        $this->assertInstanceOf(FakeSleeper::class, $sleeper);
        $this->crawlSite('alpha-trail.com');

        $this->assertNotEmpty($sleeper->sleeps);
        $this->assertGreaterThanOrEqual(1000, min($sleeper->sleeps));
    }

    public function test_crawl_delay_in_robots_txt_is_honoured(): void
    {
        $this->serveSite($this->fake(), 'slow-site.com', ['/' => ['Home', [], 'Hello'], '/a' => ['A page', [], str_repeat('word ', 80)]], "User-agent: *\nCrawl-delay: 4\n");
        $this->crawlSite('slow-site.com');

        $this->assertGreaterThanOrEqual(4000, min(app(Sleeper::class)->sleeps));
    }

    public function test_disallowed_paths_are_skipped_and_noted(): void
    {
        $this->serveSite($this->fake(), 'alpha-trail.com', [
            '/' => ['Home', [], 'Hello'], '/open' => ['Open page', [], str_repeat('open ', 80)], '/private/a' => ['Private A', [], str_repeat('x ', 80)],
        ], "User-agent: *\nDisallow: /private/\n");
        $c = $this->crawlSite('alpha-trail.com');

        $this->assertFalse($this->fake()->wasRequested('https://alpha-trail.com/private/a'));
        $this->assertSame(['/', '/open'], CompetitorPage::where('competitor_id', $c->id)->orderBy('url')->get()->map(fn ($p) => parse_url($p->url, PHP_URL_PATH))->all());
        $this->assertStringContainsString('robots.txt disallows', (string) $c->note);
    }

    public function test_site_that_blocks_us_is_marked_blocked_and_not_read(): void
    {
        $this->serveSite($this->fake(), 'closed-site.com', ['/' => ['Home', [], 'x']], "User-agent: *\nDisallow: /\n");
        $c = $this->crawlSite('closed-site.com');

        $this->assertSame('blocked', $c->crawl_status);
        $this->assertSame(0, $c->pages_found);
        $this->assertFalse($this->fake()->wasRequested('https://closed-site.com/'));
        $this->assertStringContainsString('robots.txt', (string) $c->note);
    }

    public function test_unreachable_site_fails_without_throwing_and_keeps_old_pages(): void
    {
        $project = $this->newProject();
        $c = $this->makeCompetitor($project, 'down-site.com');
        CompetitorPage::create(['competitor_id' => $c->id, 'url' => 'https://down-site.com/old', 'url_hash' => sha1('https://down-site.com/old'), 'word_count' => 100]);
        $this->fake()->addError('https://down-site.com/robots.txt', FetchResult::ERR_CONNECTION);
        app(CompetitorCrawler::class)->crawl($c);

        $this->assertSame('failed', $c->refresh()->crawl_status);
        $this->assertSame(1, $c->pages()->count());
    }

    public function test_private_address_is_never_requested(): void
    {
        $this->resolveHostsTo(['10.0.0.5']);
        $c = $this->crawlSite('internal-site.com');

        $this->assertSame('failed', $c->crawl_status);
        $this->assertSame(0, $this->fake()->requestCount());
    }

    public function test_redirect_to_the_project_own_site_is_not_followed(): void
    {
        $project = $this->newProject();
        $this->fake()->addRedirect('https://mirror-site.com/robots.txt', 'https://example-shop.com/robots.txt');
        $c = $this->makeCompetitor($project, 'mirror-site.com');
        app(CompetitorCrawler::class)->crawl($c);

        $this->assertSame('failed', $c->refresh()->crawl_status);
        $this->assertStringContainsString('your own website', (string) $c->note);
        $this->assertFalse($this->fake()->wasRequested('https://example-shop.com/robots.txt'));
    }

    public function test_page_limit_and_noindex(): void
    {
        $pages = ['/' => ['Home', [], 'Hello']];
        for ($i = 1; $i <= 60; $i++) {
            $pages["/p{$i}"] = ["Page {$i}", [], str_repeat("topic{$i} ", 70)];
        }
        $this->serveSite($this->fake(), 'big-site.com', $pages);
        $this->fake()->addPage('https://big-site.com/hidden', '<html><head><title>Hidden</title><meta name="robots" content="noindex"></head><body>'.str_repeat('hidden ', 90).'</body></html>');
        $c = $this->crawlSite('big-site.com');

        $this->assertSame(50, $c->pages_found);
        $this->assertStringContainsString('50-page limit', (string) $c->note);
        $this->assertLessThanOrEqual(110, $this->fake()->requestCount());
        $this->assertNull(CompetitorPage::where('competitor_id', $c->id)->where('url', 'like', '%/hidden')->first());
    }

    public function test_one_failing_competitor_does_not_affect_another(): void
    {
        $this->serveCompetitorSites($this->fake());
        $project = $this->newProject();
        $good = $this->makeCompetitor($project, 'alpha-trail.com');
        $bad = $this->makeCompetitor($project, 'broken-site.com');
        $this->fake()->addError('https://broken-site.com/robots.txt', FetchResult::ERR_TIMEOUT);
        app(CompetitorRefreshService::class)->run($project);

        $this->assertSame('completed', $good->refresh()->crawl_status);
        $this->assertSame('failed', $bad->refresh()->crawl_status);
    }

    public function test_recrawl_removes_pages_that_disappeared(): void
    {
        $this->serveSite($this->fake(), 'shrink-site.com', ['/' => ['Home', [], 'x'], '/a' => ['A', [], str_repeat('alpha ', 80)], '/b' => ['B', [], str_repeat('beta ', 80)]]);
        $project = $this->newProject();
        $c = $this->makeCompetitor($project, 'shrink-site.com');
        app(CompetitorCrawler::class)->crawl($c);
        $this->assertSame(3, $c->refresh()->pages_found);

        $this->travel(2)->minutes();
        $this->serveSite($this->fake(), 'shrink-site.com', ['/' => ['Home', [], 'x'], '/a' => ['A', [], str_repeat('alpha ', 80)]]);
        $this->fake()->remove('https://shrink-site.com/b');
        app(CompetitorCrawler::class)->crawl($c);

        $this->assertSame(2, $c->refresh()->pages_found);
        $this->assertSame(2, $c->pages()->count());
    }
}
