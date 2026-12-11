<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Services\Content\MinHash;
use App\Services\Content\TextMetrics;
use DOMElement;
use DOMNode;
use DOMXPath;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Extracts SEO facts from an HTML document with Symfony DomCrawler (guide M2.7).
 *
 * Word-count rule (documented decision): the visible text of the whole document body, i.e. every text node that
 * is not inside <script>, <style>, <noscript>, <template> or <head>. Navigation, header and footer text is kept
 * because the audit modules judge the page as a visitor sees it; duplicate-content detection uses the same text.
 */
final class PageParser
{
    private const LOWER = "translate(%s,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')";

    public function parse(string $html, string $pageUrl, string $siteDomain): ParsedPage
    {
        $html = mb_check_encoding($html, 'UTF-8') ? $html : mb_scrub($html, 'UTF-8');
        $result = new ParsedPage;
        if (trim($html) === '') {
            return $result;
        }

        $crawler = new Crawler;
        $crawler->addHtmlContent($html, 'UTF-8');
        if ($crawler->count() === 0) {
            return $result;
        }

        $document = $crawler->getNode(0)?->ownerDocument;
        if ($document === null) {
            return $result;
        }
        $xpath = new DOMXPath($document);

        // <base href> changes how relative links resolve.
        $base = $pageUrl;
        $baseNode = $this->first($xpath, '//base[@href]');
        if ($baseNode instanceof DOMElement) {
            $resolved = UrlNormalizer::resolve($baseNode->getAttribute('href'), $pageUrl);
            if ($resolved !== null && preg_match('#^https?://#i', $resolved)) {
                $base = $resolved;
            }
        }

        $result->title = $this->clean($this->first($xpath, '//title')?->textContent);
        $result->metaDescription = $this->metaContent($xpath, 'description');
        $result->robotsMeta = $this->metaContent($xpath, 'robots') ?? $this->metaContent($xpath, 'googlebot');
        if ($result->robotsMeta !== null) {
            $result->robotsMeta = mb_strtolower($result->robotsMeta);
        }
        $htmlNode = $this->first($xpath, '//html');
        $lang = $htmlNode instanceof DOMElement ? trim($htmlNode->getAttribute('lang')) : '';
        $result->lang = $lang !== '' ? mb_substr($lang, 0, 32) : null;
        $result->hasViewport = $this->first($xpath, '//meta['.sprintf(self::LOWER, '@name')."='viewport']") !== null;
        $result->hasOpenGraph = $this->first($xpath, "//meta[starts-with(@property,'og:')]") !== null;

        $canonical = $this->first($xpath, '//link[contains(concat(" ",'.sprintf(self::LOWER, '@rel').', " "), " canonical ")][@href]');
        if ($canonical instanceof DOMElement) {
            $result->canonicalUrl = UrlNormalizer::normalize(trim($canonical->getAttribute('href')), $base);
        }

        $refresh = $this->first($xpath, '//meta['.sprintf(self::LOWER, '@http-equiv')."='refresh']");
        if ($refresh instanceof DOMElement && preg_match('/url\s*=\s*[\'"]?([^\'";]+)/i', $refresh->getAttribute('content'), $m)) {
            $result->metaRefreshUrl = UrlNormalizer::normalize(trim($m[1]), $base);
        }

        // Headings in document order.
        foreach ($xpath->query('//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]') ?: [] as $node) {
            if (count($result->headings) >= 200) {
                break;
            }
            $text = mb_substr($this->clean($node->textContent) ?? '', 0, 300);
            $level = (int) $node->nodeName[1];
            $result->headings[] = ['level' => $level, 'text' => $text];
            if ($level === 1) {
                $result->h1[] = $text;
            }
        }

        $this->extractLinks($xpath, $base, $siteDomain, $result);
        $this->extractImages($xpath, $base, $result);
        $this->countResources($xpath, $base, $pageUrl, $result);
        $result->schemaTypes = $this->schemaTypes($xpath);

        // Visible text last: nothing above depends on it.
        $parts = [];
        foreach ($xpath->query('//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template or ancestor::head)]') ?: [] as $textNode) {
            $parts[] = $textNode->nodeValue;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', implode(' ', $parts)));
        if ($text !== '') {
            $result->wordCount = (int) preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\x{2019}\'\-]*/u', $text);
            $result->contentHash = sha1(mb_strtolower($text));
            $result->textExcerpt = mb_substr($text, 0, 500);
            // Module 4: fingerprint for near-duplicate detection, first ~100 words for keyword checks, readability (English only).
            $result->shingleSignature = MinHash::signature($text);
            $result->introText = mb_substr(implode(' ', array_slice(preg_split('/\s+/u', $text) ?: [], 0, 100)), 0, 1000);
            if ($result->wordCount >= (int) config('seo.rules.thresholds.min_words_for_readability') && TextMetrics::isEnglish($result->lang, $text)) {
                $result->readability = TextMetrics::fleschReadingEase($text);
            }
        }

        return $result;
    }

    private function extractLinks(DOMXPath $xpath, string $base, string $siteDomain, ParsedPage $result): void
    {
        $max = (int) config('seo.crawler.max_links_per_page');
        foreach ($xpath->query('//a[@href]') ?: [] as $a) {
            if (! $a instanceof DOMElement || count($result->links) >= $max) {
                break;
            }
            $href = trim($a->getAttribute('href'));
            if ($href === '' || $href[0] === '#') {
                continue;
            }
            $url = UrlNormalizer::normalize($href, $base);
            if ($url === null) {
                continue;
            }

            $anchor = $this->clean($a->textContent);
            if ($anchor === null || $anchor === '') {
                $img = $this->first($xpath, './/img[@alt]', $a);
                $anchor = $img instanceof DOMElement ? $this->clean($img->getAttribute('alt')) : null;
            }
            $rel = strtolower(trim($a->getAttribute('rel')));

            $result->links[] = [
                'to_url' => $url,
                'is_internal' => UrlNormalizer::isInternal($url, $siteDomain),
                'anchor_text' => $anchor !== null && $anchor !== '' ? mb_substr($anchor, 0, 500) : null,
                'rel' => $rel !== '' ? mb_substr($rel, 0, 191) : null,
                'is_nofollow' => in_array('nofollow', preg_split('/\s+/', $rel) ?: [], true),
                'had_tracking_params' => UrlNormalizer::hasTrackingParams($href),
            ];
        }
    }

    private function extractImages(DOMXPath $xpath, string $base, ParsedPage $result): void
    {
        foreach ($xpath->query('//img[@src]') ?: [] as $img) {
            if (! $img instanceof DOMElement || count($result->images) >= 2000) {
                break;
            }
            $src = UrlNormalizer::normalize(trim($img->getAttribute('src')), $base);
            if ($src === null) {
                continue;
            }
            $alt = $img->hasAttribute('alt') ? $this->clean($img->getAttribute('alt')) ?? '' : null;
            $result->images[] = [
                'src' => $src,
                'alt' => $alt !== null ? mb_substr($alt, 0, 1000) : null,
                // An empty alt is valid for decorative images but gives search engines nothing: not counted as "has alt".
                'has_alt' => $alt !== null && $alt !== '',
                'width' => $this->dimension($img->getAttribute('width')),
                'height' => $this->dimension($img->getAttribute('height')),
            ];
        }
    }

    private function countResources(DOMXPath $xpath, string $base, string $pageUrl, ParsedPage $result): void
    {
        $result->scriptsCount = $xpath->query('//script[@src]')->length ?? 0;
        $stylesheets = '//link[contains(concat(" ",'.sprintf(self::LOWER, '@rel').', " "), " stylesheet ")][@href]';
        $result->stylesheetsCount = $xpath->query($stylesheets)->length ?? 0;
        $result->imagesCount = $xpath->query('//img')->length ?? 0;

        if (! str_starts_with(strtolower($pageUrl), 'https://')) {
            return;
        }
        $sources = [
            ['//script[@src]', 'src'], [$stylesheets, 'href'], ['//img[@src]', 'src'], ['//iframe[@src]', 'src'],
            ['//source[@src]', 'src'], ['//video[@src]', 'src'], ['//audio[@src]', 'src'], ['//embed[@src]', 'src'], ['//object[@data]', 'data'],
        ];
        foreach ($sources as [$query, $attribute]) {
            foreach ($xpath->query($query) ?: [] as $node) {
                if ($node instanceof DOMElement) {
                    $resolved = UrlNormalizer::resolve(trim($node->getAttribute($attribute)), $base);
                    if ($resolved !== null && str_starts_with(strtolower($resolved), 'http://')) {
                        $result->mixedContentCount++;
                    }
                }
            }
        }
    }

    /** @return list<string> */
    private function schemaTypes(DOMXPath $xpath): array
    {
        $types = [];
        $ldQuery = '//script['.sprintf(self::LOWER, '@type')."='application/ld+json']";
        foreach ($xpath->query($ldQuery) ?: [] as $script) {
            $data = json_decode(trim($script->textContent), true);
            if (is_array($data)) {
                $this->collectTypes($data, $types, 0);
            }
        }
        foreach ($xpath->query('//*[@itemtype]') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                foreach (preg_split('/\s+/', trim($node->getAttribute('itemtype'))) ?: [] as $itemType) {
                    $name = basename(rtrim($itemType, '/'));
                    if ($name !== '') {
                        $types[] = $name;
                    }
                }
            }
        }

        return array_slice(array_values(array_unique($types)), 0, 50);
    }

    /** @param array<mixed> $data @param list<string> $types */
    private function collectTypes(array $data, array &$types, int $depth): void
    {
        if ($depth > 6) {
            return;
        }
        foreach ($data as $key => $value) {
            if ($key === '@type') {
                foreach ((array) $value as $type) {
                    if (is_string($type) && $type !== '') {
                        $types[] = mb_substr($type, 0, 100);
                    }
                }
            } elseif (is_array($value)) {
                $this->collectTypes($value, $types, $depth + 1);
            }
        }
    }

    private function metaContent(DOMXPath $xpath, string $name): ?string
    {
        $node = $this->first($xpath, '//meta['.sprintf(self::LOWER, '@name')."='{$name}'][@content]");

        return $node instanceof DOMElement ? $this->clean($node->getAttribute('content')) : null;
    }

    private function first(DOMXPath $xpath, string $query, ?DOMNode $context = null): ?DOMNode
    {
        $nodes = $context !== null ? $xpath->query($query, $context) : $xpath->query($query);

        return $nodes !== false && $nodes->length > 0 ? $nodes->item(0) : null;
    }

    private function clean(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function dimension(string $value): ?int
    {
        $value = trim($value);
        if ($value === '' || ! preg_match('/^(\d{1,6})(px)?$/i', $value, $m)) {
            return null;
        }

        return (int) $m[1];
    }
}
