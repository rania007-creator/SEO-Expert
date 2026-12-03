<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Contracts\HttpFetcher;

/**
 * Reads sitemap.xml files (guide M2.6): sitemap indexes up to 3 levels deep, .xml.gz, lastmod, same-site URLs
 * only, at most 50,000 entries. Malformed XML never aborts the crawl: whatever <loc> entries can be salvaged are
 * kept and a warning is recorded.
 */
final class SitemapReader
{
    private const SITEMAP_BODY_KB = 10240;

    private const MAX_DECOMPRESSED_BYTES = 52428800;

    public function __construct(private HttpFetcher $fetcher) {}

    /** @param list<string> $locations absolute sitemap URLs */
    public function read(array $locations, string $siteDomain): SitemapResult
    {
        $result = new SitemapResult;
        $maxEntries = (int) config('seo.crawler.max_sitemap_entries');
        $maxSitemaps = (int) config('seo.crawler.max_sitemaps');
        $maxDepth = (int) config('seo.crawler.sitemap_max_depth');

        $queue = [];
        foreach ($locations as $location) {
            $queue[] = [$location, 1];
        }
        $fetched = [];
        $seen = [];

        while ($queue !== []) {
            [$url, $depth] = array_shift($queue);
            $key = UrlNormalizer::normalize($url) ?? $url;
            if (isset($fetched[$key])) {
                continue;
            }
            if (count($fetched) >= $maxSitemaps) {
                $result->warnings[] = "Stopped reading sitemaps after {$maxSitemaps} files.";
                break;
            }
            $fetched[$key] = true;

            $response = $this->fetcher->fetch($url, new FetchOptions(maxBodyKb: self::SITEMAP_BODY_KB));
            if ($response->failed() || $response->status === null) {
                $result->warnings[] = "Sitemap {$url} could not be fetched ({$response->error}).";

                continue;
            }
            if ($response->status !== 200) {
                $result->warnings[] = "Sitemap {$url} answered HTTP {$response->status}.";

                continue;
            }
            if ($response->truncated) {
                $result->warnings[] = "Sitemap {$url} is larger than the size limit and was cut off.";
            }

            $xml = $this->decode($response->body, $url, $result);
            if ($xml === null) {
                continue;
            }

            [$isIndex, $items, $malformed] = $this->parseXml($xml);
            if ($malformed) {
                $result->warnings[] = "Sitemap {$url} is not well-formed XML; the readable entries were used.";
            }

            if ($isIndex) {
                foreach ($items as $item) {
                    if ($depth + 1 > $maxDepth) {
                        $result->warnings[] = "Sitemap index {$url} is nested deeper than {$maxDepth} levels; deeper files were skipped.";
                        break;
                    }
                    $queue[] = [$item['loc'], $depth + 1];
                }

                continue;
            }

            foreach ($items as $item) {
                $normalized = UrlNormalizer::normalize($item['loc']);
                if ($normalized === null || ! UrlNormalizer::isInternal($normalized, $siteDomain) || isset($seen[$normalized])) {
                    continue;
                }
                if (count($result->entries) >= $maxEntries) {
                    $result->warnings[] = "The sitemap has more than {$maxEntries} URLs; the rest were ignored.";
                    break 2;
                }
                $seen[$normalized] = true;
                $result->entries[] = ['url' => $normalized, 'lastmod' => $item['lastmod']];
            }
        }

        $result->warnings = array_values(array_unique($result->warnings));

        return $result;
    }

    private function decode(string $body, string $url, SitemapResult $result): ?string
    {
        if (str_starts_with($body, "\x1f\x8b")) {
            $decoded = @gzdecode($body, self::MAX_DECOMPRESSED_BYTES);
            if ($decoded === false) {
                $result->warnings[] = "Sitemap {$url} could not be decompressed.";

                return null;
            }
            $body = $decoded;
        }
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $body) ?? $body;
        if (! mb_check_encoding($body, 'UTF-8')) {
            $body = mb_scrub($body, 'UTF-8');
        }

        // Entity declarations are never legitimate in a sitemap and are the basis of "billion laughs" attacks.
        if (stripos($body, '<!ENTITY') !== false) {
            $result->warnings[] = "Sitemap {$url} contains entity declarations and was ignored.";

            return null;
        }

        return $body;
    }

    /** @return array{0: bool, 1: list<array{loc: string, lastmod: string|null}>, 2: bool} [isIndex, items, malformed] */
    private function parseXml(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document !== false) {
            $isIndex = strtolower($document->getName()) === 'sitemapindex';
            $items = [];
            foreach ($document->children() as $child) {
                $loc = trim((string) $child->loc);
                if ($loc !== '') {
                    $lastmod = trim((string) $child->lastmod);
                    $items[] = ['loc' => html_entity_decode($loc, ENT_QUOTES | ENT_XML1), 'lastmod' => $lastmod !== '' ? mb_substr($lastmod, 0, 40) : null];
                }
            }

            return [$isIndex, $items, false];
        }

        // Salvage what is readable.
        $isIndex = stripos($xml, '<sitemapindex') !== false;
        $items = [];
        if (preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]]+?)\s*(?:\]\]>)?\s*</loc>#i', $xml, $matches)) {
            foreach ($matches[1] as $loc) {
                $items[] = ['loc' => html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1), 'lastmod' => null];
            }
        }

        return [$isIndex, $items, true];
    }
}
