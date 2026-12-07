<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class CanonicalMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'CANONICAL_MISSING';
    }

    public function title(): string
    {
        return 'Canonical tag missing';
    }

    public function explanation(): string
    {
        return 'The page does not declare its preferred address with a canonical tag.';
    }

    public function whyItMatters(): string
    {
        return 'Without it, copies of the page (with tracking parameters, www or http variants) can compete with each other in search results.';
    }

    public function howToFix(): array
    {
        return [
            'Add <link rel="canonical" href="..."> to the <head> of the page, pointing to its own preferred address.',
            'Most SEO plugins and CMSs can add this to every page automatically.',
        ];
    }

    public function actionHint(): string
    {
        return 'canonical_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->htmlPages()->whereNull('canonical_url')->where('is_indexable', true)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, ['current' => 'no canonical tag', 'expected' => 'canonical pointing to this page', 'details' => 'The page has no <link rel="canonical">.']);
        }
    }
}
