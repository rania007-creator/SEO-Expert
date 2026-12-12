<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class LowInternalLinksRule extends AbstractRule
{
    public function code(): string
    {
        return 'LOW_INTERNAL_LINKS';
    }

    public function title(): string
    {
        return 'Few internal links to this page';
    }

    public function explanation(): string
    {
        return 'Only a few pages of your site link to this page.';
    }

    public function whyItMatters(): string
    {
        return 'Internal links pass importance to a page and help visitors find it. A page with a single link is easy to miss.';
    }

    public function howToFix(): array
    {
        return [
            'Link to the page from related articles, menus or hub pages.',
            'Use descriptive link text that contains the topic.',
        ];
    }

    public function actionHint(): string
    {
        return 'internal_link_add';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $min = (int) $ctx->threshold('low_inbound_links');
        foreach ($ctx->indexablePages()->where('depth', '>', 0)->where('is_orphan', false)->where('inbound_links', '<', $min)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $page->inbound_links.' internal link(s)', 'expected' => 'at least '.$min,
                'details' => 'Only '.$page->inbound_links.' page(s) link to this page.', 'count' => (int) $page->inbound_links,
            ]);
        }
    }
}
