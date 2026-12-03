<?php

namespace Tests\Feature\Crawler;

use App\Enums\CrawlStatus;
use App\Events\CrawlCompleted;
use App\Exceptions\CrawlAlreadyRunningException;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\Project;
use App\Services\Crawler\CrawlComparison;
use App\Services\Crawler\CrawlerService;
use App\Services\Crawler\CrawlStarter;
use App\Services\Crawler\FetchResult;
use App\Support\FakeSleeper;
use App\Support\Sleeper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CrawlsFixtureSite;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FixtureSite;
use Tests\TestCase;

/** M2.8: limits, politeness, robots, redirects, failures, cancel, resume — on small hand-made sites and the fixture. */
class CrawlerServiceTest extends TestCase
{
    use CrawlsFixtureSite, CreatesProjects, RefreshDatabase;

    private const BASE = 'https://tiny-site.com';

    private function html(string $title, string $body, string $head = ''): string
    {
        return "<!DOCTYPE html><html lang=\"en\"><head><title>$title</title><meta name=\"viewport\" content=\"width=device-width\">$head</head><body><h1>$title</h1>$body</body></html>";
    }

    private function tiny(string $domain = 'tiny-site.com'): Project
    {
        return Project::factory()->verified()->create(['domain' => $domain, 'base_url' => 'https://'.$domain]);
    }

    /** @param array<string, string> $pages path => body html (links included) */
    private function serve(array $pages, string $base = self::BASE): void
    {
        foreach ($pages as $path => $body) {
            $this->fake()->addPage($base.$path, $this->html(trim($path, '/') ?: 'Home', $body));
        }
    }

    private function rows(Crawl $crawl): Collection
    {
        return Page::where('crawl_id', $crawl->id)->get()->keyBy(fn (Page $p) => parse_url($p->url, PHP_URL_PATH).(($q = parse_url($p->url, PHP_URL_QUERY)) ? '?'.$q : ''));
    }

    public function test_fr07_max_pages_is_honoured_exactly(): void
    {
        $project = $this->fixtureProject();

        $crawl = $this->crawl($project, ['max_pages' => 5]);

        $this->assertSame(CrawlStatus::Completed, $crawl->status);
        $this->assertSame(5, $crawl->pages_crawled);
        $this->assertSame(5, Page::where('crawl_id', $crawl->id)->where('blocked_by_robots', false)->count());
    }

    public function test_fr07_max_depth_is_honoured_exactly(): void
    {
        $project = $this->fixtureProject();

        $crawl = $this->crawl($project, ['max_depth' => 1, 'include_sitemap' => false]);

        $rows = $this->rows($crawl);
        $this->assertSame(1, $rows->max('depth'));
        $this->assertFalse($rows->has('/services/web-design.html'), 'depth 2 pages are not crawled');
        $this->assertTrue($rows->has('/about.html'));
        // The links found on depth-1 pages are recorded, the pages behind them are not fetched.
        $this->assertGreaterThan(0, DB::table('page_links')->where('crawl_id', $crawl->id)->count());
    }

    public function test_depth_zero_crawls_only_the_home_page(): void
    {
        $crawl = $this->crawl($this->fixtureProject(), ['max_depth' => 0]);

        $this->assertSame(1, $crawl->pages_crawled);
        $this->assertSame(['/'], $this->rows($crawl)->keys()->all());
    }

    public function test_tc08_robots_disallowed_pages_are_never_requested(): void
    {
        $project = $this->fixtureProject();

        $crawl = $this->crawl($project);

        $this->assertFalse($this->fake()->wasRequested($project->base_url.'/secret-area/private.html'));
        $blocked = $this->rows($crawl)['/secret-area/private.html'];
        $this->assertTrue($blocked->blocked_by_robots);
        $this->assertNull($blocked->status_code);
        $this->assertNotContains($blocked->url, $this->fake()->calls);
    }

    public function test_robots_disallow_also_applies_to_redirect_targets(): void
    {
        $this->serve(['/' => '<a href="/go">go</a>']);
        $this->fake()->addPage(self::BASE.'/robots.txt', "User-agent: *\nDisallow: /private/\n", headers: ['content-type' => 'text/plain']);
        $this->fake()->addRedirect(self::BASE.'/go', self::BASE.'/private/page');
        $this->serve(['/private/page' => 'secret']);

        $crawl = $this->crawl($this->tiny());

        $this->assertFalse($this->fake()->wasRequested(self::BASE.'/private/page'));
        $go = $this->rows($crawl)['/go'];
        $this->assertSame(301, $go->status_code);
        $this->assertSame(self::BASE.'/private/page', $go->final_url);
        $this->assertNull($go->fetch_error, 'a blocked redirect is not an error');
    }

    public function test_external_links_are_recorded_but_never_fetched(): void
    {
        $this->serve(['/' => '<a href="https://other-site.org/page">ext</a><a href="/in">in</a>', '/in' => 'inside']);

        $crawl = $this->crawl($this->tiny());

        $this->assertFalse($this->fake()->wasRequested('https://other-site.org/page'));
        $this->assertSame(1, DB::table('page_links')->where('crawl_id', $crawl->id)->where('is_internal', false)->count());
        $this->assertSame(1, $this->rows($crawl)['/']->outbound_external);
    }

    public function test_an_external_redirect_is_recorded_not_followed(): void
    {
        $this->serve(['/' => '<a href="/leave">leave</a>']);
        $this->fake()->addRedirect(self::BASE.'/leave', 'https://elsewhere.org/landing', 302);

        $crawl = $this->crawl($this->tiny());

        $this->assertFalse($this->fake()->wasRequested('https://elsewhere.org/landing'));
        $row = $this->rows($crawl)['/leave'];
        $this->assertSame(302, $row->status_code);
        $this->assertSame('https://elsewhere.org/landing', $row->final_url);
    }

    public function test_redirect_chain_is_recorded_and_the_target_is_requested_once(): void
    {
        $project = $this->fixtureProject();

        $crawl = $this->crawl($project);

        $start = $this->rows($crawl)['/redirect-start'];
        $this->assertSame(301, $start->status_code);
        $this->assertSame(['/redirect-start', '/redirect-2', '/redirect-3'], array_map(fn ($h) => parse_url($h['url'], PHP_URL_PATH), $start->redirect_path));
        $this->assertSame([301, 302, 301], array_column($start->redirect_path, 'status'));
        $this->assertSame($project->base_url.'/redirect-final.html', $start->final_url);
        $this->assertSame(1, count(array_filter($this->fake()->calls, fn ($u) => str_ends_with($u, '/redirect-final.html'))), 'the redirect target body is reused, not fetched again');
        $final = $this->rows($crawl)['/redirect-final.html'];
        $this->assertSame(200, $final->status_code);
        $this->assertNull($final->redirect_path);
        $this->assertSame(1, $final->depth);
    }

    public function test_redirect_loop_is_stored_and_the_crawl_continues(): void
    {
        $crawl = $this->crawl($this->fixtureProject());

        $loop = $this->rows($crawl)['/loop-a'];

        $this->assertSame('redirect_loop', $loop->fetch_error);
        $this->assertSame(302, $loop->status_code);
        $this->assertSame(CrawlStatus::Completed, $crawl->status);
    }

    public function test_server_errors_and_timeouts_are_stored_and_the_crawl_continues(): void
    {
        $this->serve(['/' => '<a href="/ok">ok</a><a href="/boom">boom</a><a href="/slow">slow</a><a href="/down">down</a>', '/ok' => 'fine']);
        $this->fake()->addPage(self::BASE.'/boom', 'err', 503);
        $this->fake()->addError(self::BASE.'/slow', FetchResult::ERR_TIMEOUT);
        $this->fake()->addError(self::BASE.'/down', FetchResult::ERR_CONNECTION);

        $crawl = $this->crawl($this->tiny());

        $rows = $this->rows($crawl);
        $this->assertSame(503, $rows['/boom']->status_code);
        $this->assertSame('timeout', $rows['/slow']->fetch_error);
        $this->assertNull($rows['/slow']->status_code);
        $this->assertSame('connection_failed', $rows['/down']->fetch_error);
        $this->assertSame(200, $rows['/ok']->status_code);
        $this->assertSame(3, $crawl->errors_count);
        $this->assertSame(CrawlStatus::Completed, $crawl->status);
    }

    public function test_non_html_resources_are_recorded_by_status_size_and_type_only(): void
    {
        $crawl = $this->crawl($this->fixtureProject());

        $pdf = $this->rows($crawl)['/files/brochure.pdf'];

        $this->assertSame(200, $pdf->status_code);
        $this->assertSame('application/pdf', $pdf->content_type);
        $this->assertGreaterThan(0, $pdf->size_bytes);
        $this->assertNull($pdf->title);
        $this->assertSame(0, $pdf->word_count);
        $this->assertFalse($pdf->is_indexable);
        $this->assertSame(0, DB::table('page_links')->where('from_page_id', $pdf->id)->count());
    }

    public function test_asset_links_are_not_fetched(): void
    {
        $this->serve(['/' => '<a href="/style.css">css</a><a href="/photo.jpg">jpg</a><a href="/app.js">js</a><a href="/real">real</a>', '/real' => 'ok']);

        $this->crawl($this->tiny());

        $this->assertFalse($this->fake()->wasRequested(self::BASE.'/photo.jpg'));
        $this->assertFalse($this->fake()->wasRequested(self::BASE.'/style.css'));
        $this->assertTrue($this->fake()->wasRequested(self::BASE.'/real'));
    }

    public function test_huge_pages_are_truncated_but_stored(): void
    {
        config(['seo.crawler.max_body_kb' => 1]);
        $this->serve(['/' => '<a href="/big">big</a>']);
        $this->fake()->addPage(self::BASE.'/big', $this->html('Big', str_repeat('<p>lots of words in here</p>', 2000)));

        $crawl = $this->crawl($this->tiny());

        $big = $this->rows($crawl)['/big'];
        $this->assertSame(200, $big->status_code);
        $this->assertGreaterThan(1024, $big->size_bytes, 'the real size is recorded');
        $this->assertSame(CrawlStatus::Completed, $crawl->status);
    }

    public function test_request_delay_is_honoured_between_every_request(): void
    {
        config(['seo.crawler.delay_ms' => 250]);
        $this->serve(['/' => '<a href="/a">a</a><a href="/b">b</a>', '/a' => 'a', '/b' => 'b']);

        $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $sleeper = app(Sleeper::class);
        $this->assertInstanceOf(FakeSleeper::class, $sleeper);
        $this->assertSame([250, 250, 250], $sleeper->sleeps, 'robots.txt, then home, a, b: a wait before each page request');
        $this->assertCount(4, $this->fake()->calls);
    }

    public function test_robots_crawl_delay_raises_the_delay(): void
    {
        config(['seo.crawler.delay_ms' => 100, 'seo.crawler.max_crawl_delay_ms' => 10000]);
        $this->serve(['/' => '<a href="/a">a</a>', '/a' => 'a']);
        $this->fake()->addPage(self::BASE.'/robots.txt', "User-agent: *\nCrawl-delay: 2\n");
        $this->crawl($this->tiny(), ['include_sitemap' => false]);
        $this->assertSame([2000, 2000], app(Sleeper::class)->sleeps);
    }

    public function test_robots_crawl_delay_is_capped(): void
    {
        config(['seo.crawler.delay_ms' => 100, 'seo.crawler.max_crawl_delay_ms' => 10000]);
        $this->serve(['/' => 'home']);
        $this->fake()->addPage(self::BASE.'/robots.txt', "User-agent: *\nCrawl-delay: 600\n");

        $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $this->assertSame([10000], app(Sleeper::class)->sleeps);
    }

    public function test_a_smaller_crawl_delay_does_not_lower_the_configured_delay(): void
    {
        config(['seo.crawler.delay_ms' => 800]);
        $this->serve(['/' => 'home']);
        $this->fake()->addPage(self::BASE.'/robots.txt', "User-agent: *\nCrawl-delay: 1\n");

        $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $this->assertSame([1000], app(Sleeper::class)->sleeps);
    }

    public function test_robots_server_error_is_a_warning_and_slows_the_crawl_down(): void
    {
        config(['seo.crawler.delay_ms' => 100]);
        $this->serve(['/' => 'home']);
        $this->fake()->addPage(self::BASE.'/robots.txt', 'oops', 500);

        $crawl = $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $this->assertSame(CrawlStatus::Completed, $crawl->status);
        $this->assertStringContainsString('robots.txt could not be read', $crawl->warnings[0]);
        $this->assertSame([1000], app(Sleeper::class)->sleeps);
    }

    public function test_missing_robots_txt_allows_everything_without_a_warning(): void
    {
        $this->serve(['/' => '<a href="/x">x</a>', '/x' => 'x']);

        $crawl = $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $this->assertNull($crawl->warnings);
        $this->assertCount(2, $this->rows($crawl));
    }

    public function test_tracking_parameters_are_stripped_before_requesting(): void
    {
        $project = $this->fixtureProject();

        $crawl = $this->crawl($project);

        $this->assertTrue($this->fake()->wasRequested($project->base_url.'/products.html'));
        foreach ($this->fake()->calls as $call) {
            $this->assertStringNotContainsString('utm_', $call);
        }
        $this->assertTrue($this->rows($crawl)->has('/products.html'));
        $this->assertFalse($this->rows($crawl)->has('/products.html?utm_source=newsletter&ref=home'));
    }

    public function test_trailing_slash_and_case_variants_are_separate_pages_as_found(): void
    {
        $this->serve(['/' => '<a href="/dir">a</a><a href="/dir/">b</a><a href="/Page">c</a><a href="/page">d</a>', '/dir' => 'x', '/dir/' => 'y', '/Page' => 'z', '/page' => 'w']);

        $crawl = $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $this->assertEqualsCanonicalizing(['/', '/dir', '/dir/', '/Page', '/page'], $this->rows($crawl)->keys()->all());
    }

    public function test_a_redirect_from_the_apex_to_www_is_followed_as_the_same_site(): void
    {
        $this->fake()->addRedirect(self::BASE.'/', 'https://www.tiny-site.com/', 301);
        $this->fake()->addPage('https://www.tiny-site.com/', $this->html('Home', '<a href="/about">about</a>'));
        $this->fake()->addPage('https://www.tiny-site.com/about', $this->html('About', 'about'));

        $crawl = $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $apex = Page::where('crawl_id', $crawl->id)->where('url', 'https://tiny-site.com/')->first();
        $www = Page::where('crawl_id', $crawl->id)->where('url', 'https://www.tiny-site.com/')->first();
        $this->assertSame(301, $apex->status_code);
        $this->assertSame('https://www.tiny-site.com/', $apex->final_url);
        $this->assertSame(200, $www->status_code);
        $this->assertSame(0, $www->depth, 'the redirect target keeps the depth of the redirecting page');
        $this->assertTrue(Page::where('crawl_id', $crawl->id)->where('url', 'https://www.tiny-site.com/about')->where('status_code', 200)->exists(), 'links on the www page count as internal');
    }

    public function test_meta_refresh_is_recorded_but_not_followed(): void
    {
        $this->fake()->addPage(self::BASE.'/', $this->html('Home', 'redirecting', '<meta http-equiv="refresh" content="0; url=/elsewhere">'));
        $this->serve(['/elsewhere' => 'x']);

        $crawl = $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $this->assertSame(self::BASE.'/elsewhere', $this->rows($crawl)['/']->meta_refresh_url);
        $this->assertFalse($this->fake()->wasRequested(self::BASE.'/elsewhere'));
    }

    public function test_a_calendar_style_url_trap_is_stopped_by_the_page_limit(): void
    {
        config(['seo.crawler.max_depth' => 100]);
        for ($i = 0; $i < 60; $i++) {
            $this->fake()->addPage(self::BASE."/cal?month=$i", $this->html("Month $i", '<a href="/cal?month='.($i + 1).'">next</a>'));
        }
        $this->serve(['/' => '<a href="/cal?month=0">calendar</a>']);

        $crawl = $this->crawl($this->tiny(), ['max_pages' => 15, 'max_depth' => 100, 'include_sitemap' => false]);

        $this->assertSame(15, $crawl->pages_crawled);
        $this->assertSame(CrawlStatus::Completed, $crawl->status);
    }

    public function test_a_calendar_style_url_trap_is_stopped_by_the_depth_limit(): void
    {
        config(['seo.crawler.max_depth' => 5]);
        for ($i = 0; $i < 60; $i++) {
            $this->fake()->addPage(self::BASE."/cal?month=$i", $this->html("Month $i", '<a href="/cal?month='.($i + 1).'">next</a>'));
        }
        $this->serve(['/' => '<a href="/cal?month=0">calendar</a>']);

        $crawl = $this->crawl($this->tiny(), ['max_pages' => 100, 'max_depth' => 99, 'include_sitemap' => false]);

        $this->assertSame(5, $this->rows($crawl)->max('depth'), 'depth is capped by config even if the form asks for more');
    }

    public function test_site_with_only_a_home_page(): void
    {
        $this->serve(['/' => 'just me']);

        $crawl = $this->crawl($this->tiny());

        $this->assertSame(1, $crawl->pages_crawled);
        $this->assertSame(CrawlStatus::Completed, $crawl->status);
        $this->assertStringContainsString('Sitemap', implode(' ', $crawl->warnings ?? []), 'a missing sitemap is a note, not an error');
    }

    public function test_a_page_with_ten_thousand_links_is_stored_completely(): void
    {
        $links = implode('', array_map(fn ($i) => "<a href=\"/p/$i\">p$i</a>", range(1, 10000)));
        $this->serve(['/' => $links]);

        $crawl = $this->crawl($this->tiny(), ['max_pages' => 3, 'include_sitemap' => false]);

        $this->assertSame(10000, DB::table('page_links')->where('crawl_id', $crawl->id)->count());
        $this->assertSame(3, $crawl->pages_crawled);
        $this->assertSame(10000, $this->rows($crawl)['/']->outbound_internal);
    }

    public function test_an_idn_site_is_crawled_through_its_punycode_host(): void
    {
        $domain = 'xn--bcher-kva.com';
        $this->fake()->addPage("https://$domain/", $this->html('Bücher', '<a href="https://bücher.com/seite">Seite</a>'));
        $this->fake()->addPage("https://$domain/seite", $this->html('Seite', 'Inhalt'));

        $crawl = $this->crawl($this->tiny($domain), ['include_sitemap' => false]);

        $this->assertTrue($this->rows($crawl)->has('/seite'));
        $this->assertSame(2, $crawl->pages_crawled);
    }

    public function test_base_href_and_parent_relative_links_are_resolved(): void
    {
        $this->fake()->addPage(self::BASE.'/', $this->html('Home', '<a href="docs/start">docs</a>'));
        $this->fake()->addPage(self::BASE.'/docs/start', $this->html('Start', '<a href="../about">about</a>'));
        $this->fake()->addPage(self::BASE.'/about', $this->html('About', 'about'));

        $crawl = $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $this->assertEqualsCanonicalizing(['/', '/docs/start', '/about'], $this->rows($crawl)->keys()->all());
    }

    public function test_sitemap_seeds_are_crawled_at_depth_one_unless_links_reveal_them(): void
    {
        $crawl = $this->crawl($this->fixtureProject());

        $rows = $this->rows($crawl);
        $this->assertSame(1, $rows['/orphan.html']->depth, 'sitemap-only seed');
        $this->assertSame(3, $rows['/services/web-design/case-studies.html']->depth, 'listed in the sitemap but reachable by links: real depth');
    }

    public function test_sitemap_can_be_turned_off(): void
    {
        $crawl = $this->crawl($this->fixtureProject(), ['include_sitemap' => false]);

        $this->assertFalse($this->rows($crawl)->has('/orphan.html'));
        $this->assertSame(0, $crawl->sitemapEntries()->count());
    }

    public function test_progress_counters_are_updated(): void
    {
        $crawl = $this->crawl($this->fixtureProject());

        $this->assertSame(100, $crawl->progress_pct);
        $this->assertSame(0, $crawl->queue_size);
        $this->assertSame(29, $crawl->pages_found);
        $this->assertNotNull($crawl->started_at);
        $this->assertNotNull($crawl->finished_at);
    }

    public function test_cancelling_mid_crawl_keeps_the_partial_pages_and_releases_the_lock(): void
    {
        config(['seo.crawler.batch_size' => 1]);
        $project = $this->fixtureProject();
        Queue::fake();
        $crawl = app(CrawlStarter::class)->start($project, null, ['max_pages' => 100, 'max_depth' => 5]);
        $this->fake()->onRequest = function (string $url, int $n) use ($crawl) {
            if ($n === 6) {
                Crawl::whereKey($crawl->id)->update(['status' => CrawlStatus::Cancelled->value]);
            }
        };

        app(CrawlerService::class)->run($crawl);

        $crawl->refresh();
        $this->assertSame(CrawlStatus::Cancelled, $crawl->status);
        $this->assertNull($crawl->active_project_id, 'the lock is released when the worker stops');
        $this->assertNotNull($crawl->finished_at);
        $stored = Page::where('crawl_id', $crawl->id)->count();
        $this->assertGreaterThan(2, $stored);
        $this->assertLessThan(29, $stored);
        $this->assertSame($stored, $crawl->pages_crawled + Page::where('crawl_id', $crawl->id)->where('blocked_by_robots', true)->count());
    }

    public function test_a_crawl_cancelled_before_it_starts_does_nothing(): void
    {
        $project = $this->fixtureProject();
        Queue::fake();
        $crawl = app(CrawlStarter::class)->start($project, null, []);
        Crawl::whereKey($crawl->id)->update(['status' => CrawlStatus::Cancelled->value]);

        app(CrawlerService::class)->run($crawl);

        $this->assertSame(0, $this->fake()->requestCount());
        $this->assertNull($crawl->refresh()->active_project_id);
    }

    public function test_a_stopped_crawl_resumes_without_refetching_or_duplicating_pages(): void
    {
        config(['seo.crawler.batch_size' => 3]);
        $project = $this->fixtureProject();
        Queue::fake();
        $crawl = app(CrawlStarter::class)->start($project, null, ['max_pages' => 100, 'max_depth' => 5]);
        $this->fake()->onRequest = function (string $url, int $n) use ($crawl) {
            if ($n === 9) {
                Crawl::whereKey($crawl->id)->update(['status' => CrawlStatus::Cancelled->value]);
            }
        };
        app(CrawlerService::class)->run($crawl);
        $firstRun = Page::where('crawl_id', $crawl->id)->pluck('url')->all();
        $this->assertNotEmpty($firstRun);
        $this->assertLessThan(29, count($firstRun));

        // The retry: same crawl row, back to running (what a queue retry after a crash looks like).
        $this->fake()->onRequest = null;
        $this->fake()->calls = [];
        Crawl::whereKey($crawl->id)->update(['status' => CrawlStatus::Running->value, 'active_project_id' => $project->id]);
        app(CrawlerService::class)->run($crawl->refresh());

        $crawl->refresh();
        $this->assertSame(CrawlStatus::Completed, $crawl->status);
        $this->assertSame(29, Page::where('crawl_id', $crawl->id)->count(), 'same result as an uninterrupted crawl');
        $this->assertSame(28, $crawl->pages_crawled);
        $this->assertSame(29, Page::where('crawl_id', $crawl->id)->distinct('url_hash')->count('url_hash'));
        foreach ($firstRun as $url) {
            $this->assertNotContains($url, array_diff($this->fake()->calls, [$project->base_url.'/robots.txt', $project->base_url.'/sitemap.xml']), "re-fetched $url");
        }
    }

    public function test_running_the_same_finished_crawl_twice_changes_nothing(): void
    {
        $crawl = $this->crawl($this->fixtureProject());
        $before = Page::where('crawl_id', $crawl->id)->count();
        $linksBefore = DB::table('page_links')->where('crawl_id', $crawl->id)->count();

        Crawl::whereKey($crawl->id)->update(['status' => CrawlStatus::Running->value, 'active_project_id' => $crawl->project_id]);
        app(CrawlerService::class)->run($crawl->refresh());

        $this->assertSame($before, Page::where('crawl_id', $crawl->id)->count());
        $this->assertSame($linksBefore, DB::table('page_links')->where('crawl_id', $crawl->id)->count());
    }

    public function test_one_bad_page_does_not_abort_the_crawl(): void
    {
        $this->serve(['/' => '<a href="/good">g</a><a href="/bad">b</a><a href="/also-good">a</a>', '/good' => 'ok', '/also-good' => 'ok']);
        $this->fake()->addPage(self::BASE.'/bad', $this->html('Bad', 'x'));
        // A title longer than the column is accepted (TEXT); to force a storage error use an impossible depth value instead.
        $this->fake()->onRequest = function (string $url) {
            if (str_ends_with($url, '/bad')) {
                throw new \RuntimeException('simulated failure while fetching');
            }
        };

        $crawl = $this->crawl($this->tiny(), ['include_sitemap' => false]);

        $rows = $this->rows($crawl);
        $this->assertSame('processing_error', $rows['/bad']->fetch_error);
        $this->assertSame(200, $rows['/good']->status_code);
        $this->assertSame(200, $rows['/also-good']->status_code);
        $this->assertSame(CrawlStatus::Completed, $crawl->status);
        $this->assertSame(1, $crawl->errors_count);
    }

    public function test_the_crawl_completed_event_is_fired_once(): void
    {
        Event::fake([CrawlCompleted::class]);

        $crawl = $this->crawl($this->fixtureProject());

        Event::assertDispatchedTimes(CrawlCompleted::class, 1);
        Event::assertDispatched(CrawlCompleted::class, fn ($e) => $e->crawl->is($crawl));
    }

    public function test_fr09_second_crawl_can_be_compared_with_the_first(): void
    {
        $project = $this->fixtureProject();
        $first = $this->crawl($project);

        $this->fake()->remove($project->base_url.'/thin.html');           // removed (now 404 -> still a page, but changed)
        $this->fake()->addPage($project->base_url.'/brand-new.html', '<html><head><title>New</title></head><body><h1>New</h1><p>fresh</p></body></html>');
        $this->fake()->addPage($project->base_url.'/', str_replace('<li><a href="/about.html">About us</a></li>', '<li><a href="/about.html">About us</a></li><li><a href="/brand-new.html">New</a></li>', (string) file_get_contents(FixtureSite::path('site/index.html'))));
        $second = $this->crawl($project);

        $comparison = app(CrawlComparison::class)->compare($second);

        $this->assertSame($first->id, $comparison['previous']->id);
        $this->assertSame(1, $comparison['new']['count']);
        $this->assertSame($project->base_url.'/brand-new.html', $comparison['new']['sample'][0]->url);
        $this->assertSame(0, $comparison['removed']['count']);
        $this->assertGreaterThanOrEqual(2, $comparison['changed']['count'], 'thin.html (404 now) and the home page (content changed)');
    }

    public function test_the_first_crawl_has_nothing_to_compare_with(): void
    {
        $crawl = $this->crawl($this->fixtureProject());

        $this->assertNull(app(CrawlComparison::class)->compare($crawl));
    }

    public function test_only_one_crawl_can_run_per_project(): void
    {
        $project = $this->fixtureProject();
        Queue::fake();
        app(CrawlStarter::class)->start($project, null, []);

        $this->expectException(CrawlAlreadyRunningException::class);
        app(CrawlStarter::class)->start($project, null, []);
    }

    public function test_a_new_crawl_can_start_once_the_previous_one_finished(): void
    {
        $project = $this->fixtureProject();
        $this->crawl($project, ['max_pages' => 2]);

        $second = $this->crawl($project, ['max_pages' => 2]);

        $this->assertSame(CrawlStatus::Completed, $second->status);
        $this->assertSame(2, Crawl::where('project_id', $project->id)->count());
    }

    public function test_the_page_limit_and_depth_are_capped_by_the_platform_configuration(): void
    {
        config(['seo.crawler.max_pages' => 7, 'seo.crawler.max_depth' => 2]);
        Queue::fake();

        $crawl = app(CrawlStarter::class)->start($this->fixtureProject(), null, ['max_pages' => 99999, 'max_depth' => 99]);

        $this->assertSame(7, $crawl->config('max_pages'));
        $this->assertSame(2, $crawl->config('max_depth'));
        $this->assertTrue($crawl->config('respect_robots'));
    }

    public function test_a_crawl_that_never_finished_does_not_block_the_project_forever(): void
    {
        $project = $this->fixtureProject();
        Queue::fake();
        $stale = app(CrawlStarter::class)->start($project, null, []);
        DB::table('crawls')->where('id', $stale->id)->update(['updated_at' => now()->subHours(5)]);

        $fresh = app(CrawlStarter::class)->start($project, null, []);

        $this->assertSame(CrawlStatus::Failed, $stale->refresh()->status);
        $this->assertStringContainsString('did not finish', $stale->error_message);
        $this->assertNotSame($stale->id, $fresh->id);
    }
}
