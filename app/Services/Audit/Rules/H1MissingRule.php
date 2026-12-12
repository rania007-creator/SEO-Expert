<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class H1MissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'H1_MISSING';
    }

    public function title(): string
    {
        return 'Missing H1 heading';
    }

    public function explanation(): string
    {
        return 'The page has no main (H1) heading.';
    }

    public function whyItMatters(): string
    {
        return 'The H1 tells visitors and search engines what the page is about. Pages without one are harder to understand and rank.';
    }

    public function howToFix(): array
    {
        return [
            'Add one H1 heading at the top of the main content.',
            'Use the main topic or keyword of the page in it.',
        ];
    }

    public function actionHint(): string
    {
        return 'heading_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->indexablePages()->where('h1_count', 0)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, ['current' => '0 H1 headings', 'expected' => '1', 'details' => 'The page has no H1 heading.']);
        }
    }
}
