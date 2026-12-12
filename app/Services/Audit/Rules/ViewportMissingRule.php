<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class ViewportMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'VIEWPORT_MISSING';
    }

    public function title(): string
    {
        return 'Missing viewport tag (mobile)';
    }

    public function explanation(): string
    {
        return 'The page has no viewport meta tag.';
    }

    public function whyItMatters(): string
    {
        return 'Without it phones show a tiny desktop version of the page. Google ranks the mobile version of your page first.';
    }

    public function howToFix(): array
    {
        return [
            'Add <meta name="viewport" content="width=device-width, initial-scale=1"> to the <head> of the page.',
            'Check the page on a phone afterwards.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->htmlPages()->where('has_viewport', false)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, ['current' => 'no viewport tag', 'expected' => 'width=device-width, initial-scale=1', 'details' => 'The page is not set up for mobile screens.']);
        }
    }
}
