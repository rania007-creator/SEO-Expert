<?php

namespace Tests\Feature\Crawler;

use App\Enums\CrawlStatus;
use App\Models\Crawl;
use App\Models\Page;
use App\Models\PageLink;
use App\Models\SitemapEntry;
use App\Services\Crawler\LinkGraph;
use App\Services\Crawler\UrlNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** M2.9: link resolution, inbound/outbound counts, sitemap flags and orphan detection. */
class LinkGraphTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private Crawl $crawl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crawl = Crawl::factory()->forProject($this->createProject())->create();
    }

    private function page(string $path, array $attributes = [], ?Crawl $crawl = null): Page
    {
        $crawl ??= $this->crawl;
        $url = 'https://example.com'.$path;

        return Page::factory()->forCrawl($crawl)->withUrl($url)->create(['depth' => $path === '/' ? 0 : 1] + $attributes);
    }

    private function link(Page $from, string $path, bool $internal = true): PageLink
    {
        $url = ($internal ? 'https://example.com' : 'https://other.com').$path;

        return PageLink::create([
            'crawl_id' => $from->crawl_id, 'from_page_id' => $from->id, 'to_url' => $url, 'to_url_hash' => UrlNormalizer::hash($url),
            'is_internal' => $internal, 'anchor_text' => 'a', 'is_nofollow' => false,
        ]);
    }

    private function sitemap(string $path, ?Crawl $crawl = null): SitemapEntry
    {
        $url = 'https://example.com'.$path;

        return SitemapEntry::create(['crawl_id' => ($crawl ?? $this->crawl)->id, 'url' => $url, 'url_hash' => UrlNormalizer::hash($url)]);
    }

    private function graph(?Crawl $crawl = null): void
    {
        app(LinkGraph::class)->process($crawl ?? $this->crawl);
    }

    public function test_links_are_resolved_to_pages_and_counted(): void
    {
        $home = $this->page('/');
        $a = $this->page('/a');
        $b = $this->page('/b');
        $this->link($home, '/a');
        $this->link($home, '/b');
        $this->link($a, '/b');
        $this->link($a, '/b');              // same source twice: counted once as inbound
        $this->link($b, '/b');              // self link: ignored
        $this->link($a, '/x', internal: false);
        $unresolved = $this->link($a, '/never-crawled');

        $this->graph();

        $this->assertSame($a->id, PageLink::where('from_page_id', $home->id)->where('to_url', 'https://example.com/a')->value('to_page_id'));
        $this->assertNull($unresolved->refresh()->to_page_id);
        $this->assertSame(0, $home->refresh()->inbound_links);
        $this->assertSame(1, $a->refresh()->inbound_links);
        $this->assertSame(2, $b->refresh()->inbound_links, 'distinct linking pages, self link ignored');
        $this->assertSame(2, $home->outbound_internal);
        $this->assertSame(3, $a->refresh()->outbound_internal);
        $this->assertSame(1, $a->outbound_external);
    }

    public function test_pages_in_the_sitemap_are_flagged_and_entries_compared_with_the_crawl(): void
    {
        $ok = $this->page('/ok');
        $broken = $this->page('/broken', ['status_code' => 404]);
        $blocked = $this->page('/blocked', ['status_code' => null, 'blocked_by_robots' => true]);
        $this->page('/not-in-sitemap');
        $okEntry = $this->sitemap('/ok');
        $brokenEntry = $this->sitemap('/broken');
        $blockedEntry = $this->sitemap('/blocked');
        $missingEntry = $this->sitemap('/never-crawled');

        $this->graph();

        $this->assertTrue($ok->refresh()->in_sitemap);
        $this->assertTrue($broken->refresh()->in_sitemap);
        $this->assertFalse(Page::where('crawl_id', $this->crawl->id)->where('url', 'like', '%not-in-sitemap')->value('in_sitemap'));
        $this->assertTrue($okEntry->refresh()->crawled);
        $this->assertFalse($okEntry->has_error);
        $this->assertSame($ok->id, $okEntry->page_id);
        $this->assertTrue($brokenEntry->refresh()->crawled);
        $this->assertTrue($brokenEntry->has_error);
        $this->assertFalse($blockedEntry->refresh()->crawled, 'a page that was never requested is not "crawled"');
        $this->assertFalse($blockedEntry->has_error);
        $this->assertFalse($missingEntry->refresh()->crawled);
        $this->assertNull($missingEntry->page_id);
    }

    public function test_a_page_in_the_sitemap_without_inbound_links_is_an_orphan(): void
    {
        $this->page('/');
        $orphan = $this->page('/orphan');
        $linked = $this->page('/linked');
        $this->link(Page::where('url', 'https://example.com/')->first(), '/linked');
        $this->sitemap('/orphan');
        $this->sitemap('/linked');

        $this->graph();

        $this->assertTrue($orphan->refresh()->is_orphan);
        $this->assertFalse($linked->refresh()->is_orphan);
    }

    public function test_the_home_page_is_never_an_orphan(): void
    {
        $home = $this->page('/');
        $this->sitemap('/');

        $this->graph();

        $this->assertFalse($home->refresh()->is_orphan);
    }

    public function test_a_page_with_no_inbound_links_that_is_neither_in_the_sitemap_nor_known_is_not_an_orphan(): void
    {
        $stray = $this->page('/stray');

        $this->graph();

        $this->assertFalse($stray->refresh()->is_orphan);
    }

    public function test_a_page_known_from_the_previous_crawl_is_an_orphan_when_it_lost_its_links(): void
    {
        $previous = $this->crawl;
        $previous->update(['status' => CrawlStatus::Completed]);
        $this->crawl = Crawl::factory()->forProject($previous->project)->create();
        $this->page('/was-linked', crawl: $previous);
        $lost = $this->page('/was-linked');
        $new = $this->page('/brand-new');

        $this->graph();

        $this->assertTrue($lost->refresh()->is_orphan);
        $this->assertFalse($new->refresh()->is_orphan, 'unknown before and not in the sitemap');
    }

    public function test_only_completed_earlier_crawls_count_as_previous(): void
    {
        $failed = $this->crawl;
        $failed->update(['status' => CrawlStatus::Failed]);
        $this->crawl = Crawl::factory()->forProject($failed->project)->create();
        $this->page('/x', crawl: $failed);
        $page = $this->page('/x');

        $this->graph();

        $this->assertFalse($page->refresh()->is_orphan);
    }

    public function test_a_redirect_target_is_not_an_orphan(): void
    {
        $home = $this->page('/');
        $old = $this->page('/old', ['status_code' => 301, 'final_url' => 'https://example.com/new']);
        $new = $this->page('/new');
        $this->link($home, '/old');
        $this->sitemap('/new');

        $this->graph();

        $this->assertFalse($new->refresh()->is_orphan, 'its only inbound link goes through the redirect');
        $this->assertSame(0, $new->inbound_links, 'direct links are counted as they are');
    }

    public function test_error_and_redirect_pages_are_never_orphans(): void
    {
        $gone = $this->page('/gone', ['status_code' => 404]);
        $moved = $this->page('/moved', ['status_code' => 301, 'final_url' => 'https://example.com/elsewhere']);
        $this->sitemap('/gone');
        $this->sitemap('/moved');

        $this->graph();

        $this->assertFalse($gone->refresh()->is_orphan);
        $this->assertFalse($moved->refresh()->is_orphan);
    }

    public function test_only_the_given_crawl_is_touched(): void
    {
        $other = Crawl::factory()->forProject($this->crawl->project)->create();
        $page = $this->page('/orphan');
        $otherPage = $this->page('/orphan', crawl: $other);
        $this->sitemap('/orphan');
        $this->sitemap('/orphan', $other);

        $this->graph();

        $this->assertTrue($page->refresh()->is_orphan);
        $this->assertFalse($otherPage->refresh()->is_orphan);
        $this->assertFalse($otherPage->in_sitemap);
    }
}
