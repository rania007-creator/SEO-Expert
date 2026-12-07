<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class BlockedByRobotsRule extends AbstractRule
{
    public function code(): string
    {
        return 'BLOCKED_BY_ROBOTS_UNEXPECTED';
    }

    public function title(): string
    {
        return 'Important page blocked by robots.txt';
    }

    public function explanation(): string
    {
        return 'robots.txt forbids search engines from visiting this address, but the page is listed in your sitemap or linked from your own pages.';
    }

    public function whyItMatters(): string
    {
        return 'The sitemap and your links say "please index this", robots.txt says "keep out". Search engines cannot read the page and it may rank poorly or show without a description.';
    }

    public function howToFix(): array
    {
        return [
            'Open robots.txt and find the Disallow rule that matches this address.',
            'If the page should be found, remove or narrow that rule.',
            'If the page should stay private, remove it from the sitemap and from internal links.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $query = $ctx->pages()->where('blocked_by_robots', true)->where(fn ($q) => $q->where('in_sitemap', true)->orWhere('inbound_links', '>', 0));

        foreach ($query->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => 'blocked by robots.txt', 'expected' => 'crawlable',
                'details' => $page->in_sitemap ? 'The page is listed in the sitemap.' : "The page is linked from {$page->inbound_links} page(s).",
                'in_sitemap' => (bool) $page->in_sitemap, 'inbound_links' => $page->inbound_links,
            ]);
        }
    }
}
