<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class OrphanPageRule extends AbstractRule
{
    public function code(): string
    {
        return 'ORPHAN_PAGE';
    }

    public function title(): string
    {
        return 'Orphan page (no internal links)';
    }

    public function explanation(): string
    {
        return 'No other page of your site links to this page. It is only known from the sitemap or from an earlier crawl.';
    }

    public function whyItMatters(): string
    {
        return 'Visitors cannot navigate to it, and search engines treat pages without internal links as unimportant.';
    }

    public function howToFix(): array
    {
        return [
            'Link to the page from related pages, menus or hub pages using descriptive link text.',
            'If the page is no longer needed, remove it (and its sitemap entry) or redirect it.',
        ];
    }

    public function actionHint(): string
    {
        return 'internal_link_add';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->crawledPages()->where('is_orphan', true)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => '0 internal links', 'expected' => 'at least 1',
                'details' => $page->in_sitemap ? 'The page is in the sitemap but no page links to it.' : 'The page was linked in an earlier crawl but no page links to it now.',
                'in_sitemap' => (bool) $page->in_sitemap,
            ]);
        }
    }
}
