<?php

namespace Tests\Unit\Crawler;

use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Crawler\FetchResult;
use App\Services\Crawler\SitemapReader;
use Tests\TestCase;

/** M2.6: urlset, index, gzip, malformed XML, cross-domain URLs, caps. */
class SitemapReaderTest extends TestCase
{
    private FakeHttpFetcher $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeHttpFetcher;
    }

    private function urlset(array $urls, string $extra = ''): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url => $lastmod) {
            if (is_int($url)) {
                [$url, $lastmod] = [$lastmod, null];
            }
            $xml .= '<url><loc>'.$url.'</loc>'.($lastmod ? "<lastmod>$lastmod</lastmod>" : '').'</url>';
        }

        return $xml.$extra.'</urlset>';
    }

    private function index(array $sitemaps): string
    {
        return '<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn ($s) => "<sitemap><loc>$s</loc></sitemap>", $sitemaps)).'</sitemapindex>';
    }

    private function read(array $locations = ['https://example.com/sitemap.xml'])
    {
        return (new SitemapReader($this->fake))->read($locations, 'example.com');
    }

    public function test_reads_urls_and_lastmod(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', $this->urlset(['https://example.com/' => '2026-01-01', 'https://example.com/a' => '2026-02-02T10:00:00+00:00']), headers: ['content-type' => 'application/xml']);

        $r = $this->read();

        $this->assertSame([['url' => 'https://example.com/', 'lastmod' => '2026-01-01'], ['url' => 'https://example.com/a', 'lastmod' => '2026-02-02T10:00:00+00:00']], $r->entries);
        $this->assertSame([], $r->warnings);
    }

    public function test_urls_are_normalized_deduplicated_and_cross_domain_urls_are_dropped(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', $this->urlset([
            'https://example.com/a?utm_source=x', 'https://example.com/a', 'https://www.example.com/b', 'https://other.com/c', 'https://sub.example.com/d', 'mailto:x@example.com',
        ]));

        $this->assertSame(['https://example.com/a', 'https://www.example.com/b'], array_column($this->read()->entries, 'url'));
    }

    public function test_sitemap_index_is_followed(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', $this->index(['https://example.com/s1.xml', 'https://example.com/s2.xml']));
        $this->fake->addPage('https://example.com/s1.xml', $this->urlset(['https://example.com/one']));
        $this->fake->addPage('https://example.com/s2.xml', $this->urlset(['https://example.com/two']));

        $this->assertSame(['https://example.com/one', 'https://example.com/two'], array_column($this->read()->entries, 'url'));
    }

    public function test_index_depth_is_limited_to_three_levels(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', $this->index(['https://example.com/l2.xml']));
        $this->fake->addPage('https://example.com/l2.xml', $this->index(['https://example.com/l3.xml']));
        $this->fake->addPage('https://example.com/l3.xml', $this->index(['https://example.com/l4.xml']));
        $this->fake->addPage('https://example.com/l4.xml', $this->urlset(['https://example.com/too-deep']));

        $r = $this->read();

        $this->assertSame([], $r->entries);
        $this->assertNotEmpty(array_filter($r->warnings, fn ($w) => str_contains($w, 'nested deeper')));
        $this->assertFalse($this->fake->wasRequested('https://example.com/l4.xml'));
    }

    public function test_an_index_that_references_itself_terminates(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', $this->index(['https://example.com/sitemap.xml', 'https://example.com/other.xml']));
        $this->fake->addPage('https://example.com/other.xml', $this->index(['https://example.com/sitemap.xml']));

        $this->assertSame([], $this->read()->entries);
        $this->assertSame(2, $this->fake->requestCount());
    }

    public function test_gzip_sitemaps_are_decompressed(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml.gz', gzencode($this->urlset(['https://example.com/zipped'])), headers: ['content-type' => 'application/x-gzip']);

        $this->assertSame(['https://example.com/zipped'], array_column($this->read(['https://example.com/sitemap.xml.gz'])->entries, 'url'));
    }

    public function test_gzip_body_labelled_as_xml_is_still_decompressed(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', gzencode($this->urlset(['https://example.com/zipped'])), headers: ['content-type' => 'application/xml']);

        $this->assertSame(['https://example.com/zipped'], array_column($this->read()->entries, 'url'));
    }

    public function test_corrupt_gzip_gives_a_warning(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', "\x1f\x8bnot really gzip", headers: ['content-type' => 'application/x-gzip']);

        $r = $this->read();

        $this->assertSame([], $r->entries);
        $this->assertStringContainsString('could not be decompressed', $r->warnings[0]);
    }

    public function test_malformed_xml_is_salvaged_with_a_warning(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', '<urlset><url><loc>https://example.com/ok</loc></url><url><loc>https://example.com/also</loc></url><url><loc>https://example.com/cut');

        $r = $this->read();

        $this->assertSame(['https://example.com/ok', 'https://example.com/also'], array_column($r->entries, 'url'));
        $this->assertStringContainsString('not well-formed', $r->warnings[0]);
    }

    public function test_entities_in_loc_are_decoded(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', $this->urlset(['https://example.com/a?x=1&amp;y=2']));

        $this->assertSame(['https://example.com/a?x=1&y=2'], array_column($this->read()->entries, 'url'));
    }

    public function test_entity_declarations_are_refused(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;&a;">]><urlset><url><loc>https://example.com/&b;</loc></url></urlset>');

        $r = $this->read();

        $this->assertSame([], $r->entries);
        $this->assertStringContainsString('entity declarations', $r->warnings[0]);
    }

    public function test_missing_sitemap_is_a_warning_not_an_error(): void
    {
        $r = $this->read();

        $this->assertSame([], $r->entries);
        $this->assertStringContainsString('HTTP 404', $r->warnings[0]);
    }

    public function test_network_failure_is_a_warning(): void
    {
        $this->fake->addError('https://example.com/sitemap.xml', FetchResult::ERR_TIMEOUT);

        $this->assertStringContainsString('could not be fetched', $this->read()->warnings[0]);
    }

    public function test_entry_cap_is_enforced(): void
    {
        config(['seo.crawler.max_sitemap_entries' => 3]);
        $this->fake->addPage('https://example.com/sitemap.xml', $this->urlset(array_map(fn ($i) => "https://example.com/p$i", range(1, 10))));

        $r = $this->read();

        $this->assertCount(3, $r->entries);
        $this->assertStringContainsString('more than 3 URLs', $r->warnings[0]);
    }

    public function test_the_number_of_sitemap_files_is_capped(): void
    {
        config(['seo.crawler.max_sitemaps' => 2]);
        $this->fake->addPage('https://example.com/sitemap.xml', $this->index(['https://example.com/a.xml', 'https://example.com/b.xml', 'https://example.com/c.xml']));
        foreach (['a', 'b', 'c'] as $n) {
            $this->fake->addPage("https://example.com/$n.xml", $this->urlset(["https://example.com/$n"]));
        }

        $r = $this->read();

        $this->assertSame(['https://example.com/a'], array_column($r->entries, 'url'));
        $this->assertStringContainsString('after 2 files', implode(' ', $r->warnings));
    }

    public function test_several_locations_are_merged(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', $this->urlset(['https://example.com/a']));
        $this->fake->addPage('https://example.com/news.xml', $this->urlset(['https://example.com/b', 'https://example.com/a']));

        $this->assertSame(['https://example.com/a', 'https://example.com/b'], array_column($this->read(['https://example.com/sitemap.xml', 'https://example.com/news.xml'])->entries, 'url'));
    }

    public function test_empty_and_non_sitemap_bodies_yield_nothing(): void
    {
        $this->fake->addPage('https://example.com/sitemap.xml', '<html><body>Not a sitemap</body></html>');

        $this->assertSame([], $this->read()->entries);
    }
}
