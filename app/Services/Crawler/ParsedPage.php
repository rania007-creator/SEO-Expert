<?php

declare(strict_types=1);

namespace App\Services\Crawler;

/** Everything PageParser extracts from one HTML document. Text values come from the crawled site: never trusted. */
final class ParsedPage
{
    /**
     * @param  list<string>  $h1
     * @param  list<array{level: int, text: string}>  $headings
     * @param  list<string>  $schemaTypes
     * @param  list<int>|null  $shingleSignature  MinHash fingerprint of the text (near-duplicate detection)
     * @param  list<array{to_url: string, is_internal: bool, anchor_text: string|null, rel: string|null, is_nofollow: bool, had_tracking_params: bool}>  $links
     * @param  list<array{src: string, alt: string|null, has_alt: bool, width: int|null, height: int|null}>  $images
     */
    public function __construct(
        public ?string $title = null,
        public ?string $metaDescription = null,
        public array $h1 = [],
        public array $headings = [],
        public ?string $canonicalUrl = null,
        public ?string $robotsMeta = null,
        public ?string $lang = null,
        public bool $hasViewport = false,
        public bool $hasOpenGraph = false,
        public array $schemaTypes = [],
        public int $wordCount = 0,
        public ?string $contentHash = null,
        public ?string $textExcerpt = null,
        public array $links = [],
        public array $images = [],
        public int $scriptsCount = 0,
        public int $stylesheetsCount = 0,
        public int $imagesCount = 0,
        public int $mixedContentCount = 0,
        public ?string $metaRefreshUrl = null,
        public ?array $shingleSignature = null,
        public ?int $readability = null,
        public ?string $introText = null,
    ) {}
}
