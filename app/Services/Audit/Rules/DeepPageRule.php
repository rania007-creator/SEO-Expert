<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class DeepPageRule extends AbstractRule
{
    public function code(): string
    {
        return 'DEEP_PAGE';
    }

    public function title(): string
    {
        return 'Page buried too deep';
    }

    public function explanation(): string
    {
        return 'It takes many clicks from the home page to reach this page.';
    }

    public function whyItMatters(): string
    {
        return 'The deeper a page is, the less important it looks to search engines and the less likely visitors find it.';
    }

    public function howToFix(): array
    {
        return [
            'Link to the page from a page closer to the home page (a menu, hub page or related content).',
            'Flatten the site structure so important pages are within 3 clicks of the home page.',
        ];
    }

    public function actionHint(): string
    {
        return 'internal_link_add';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $limit = (int) $ctx->threshold('deep_page_depth');

        foreach ($ctx->crawledPages()->whereBetween('status_code', [200, 299])->where('depth', '>', $limit)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $page->depth.' clicks', 'expected' => $limit.' clicks or fewer',
                'details' => "The page is $page->depth clicks away from the home page.",
                'depth' => $page->depth,
            ]);
        }
    }
}
