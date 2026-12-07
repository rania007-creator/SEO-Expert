<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class Http4xxRule extends AbstractRule
{
    public function code(): string
    {
        return 'HTTP_4XX';
    }

    public function title(): string
    {
        return 'Broken page (4xx)';
    }

    public function explanation(): string
    {
        return 'The address answers with a client error such as 404 (not found) or 410 (gone), so the page does not exist.';
    }

    public function whyItMatters(): string
    {
        return 'Visitors land on an error page and leave. Search engines drop the page and any ranking it had.';
    }

    public function howToFix(): array
    {
        return [
            'Decide whether the page should exist.',
            'If it should, restore it or fix its address.',
            'If it moved, add a 301 redirect from the old address to the new one.',
            'If it is gone for good, remove every link and sitemap entry that points to it.',
        ];
    }

    public function actionHint(): string
    {
        return 'redirect_create';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->crawledPages()->whereBetween('status_code', [400, 499])->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $page->status_code, 'expected' => 200,
                'details' => $page->in_sitemap ? 'The page is listed in the sitemap.' : 'The page was found through a link.',
                'in_sitemap' => (bool) $page->in_sitemap,
            ]);
        }
    }
}
