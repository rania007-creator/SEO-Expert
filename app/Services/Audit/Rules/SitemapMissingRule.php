<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class SitemapMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'SITEMAP_MISSING';
    }

    public function title(): string
    {
        return 'No XML sitemap found';
    }

    public function explanation(): string
    {
        return 'No sitemap was found at /sitemap.xml or in robots.txt.';
    }

    public function whyItMatters(): string
    {
        return 'A sitemap helps search engines discover all your pages, especially new or poorly linked ones.';
    }

    public function howToFix(): array
    {
        return [
            'Create an XML sitemap (most CMSs and SEO plugins generate one).',
            'Make it available at /sitemap.xml and add a "Sitemap:" line to robots.txt.',
            'Submit it in Google Search Console.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        // Only judged when the crawl looked for a sitemap.
        if ($ctx->siteFact('sitemap_checked') === true && (int) $ctx->siteFact('sitemap_urls', 0) === 0) {
            yield $this->forSite(['url' => rtrim($ctx->project->base_url, '/').'/sitemap.xml', 'current' => 'not found', 'expected' => 'an XML sitemap', 'details' => 'No sitemap URLs were found.']);
        }
    }
}
