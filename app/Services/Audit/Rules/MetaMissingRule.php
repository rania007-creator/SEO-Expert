<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class MetaMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'META_MISSING';
    }

    public function title(): string
    {
        return 'Missing meta description';
    }

    public function explanation(): string
    {
        return 'The page has no meta description, or it is empty.';
    }

    public function whyItMatters(): string
    {
        return 'The description is the text under your title in search results. Without it the search engine picks a random piece of the page, which is rarely the best pitch.';
    }

    public function howToFix(): array
    {
        return [
            'Add a <meta name="description" content="..."> tag to the <head> of the page.',
            'Summarise the page in 70 to 160 characters and invite the visitor to click.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_description_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->indexablePages()->whereRaw("TRIM(IFNULL(meta_description, '')) = ''")->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => 'no description', 'expected' => $ctx->threshold('meta_min').' to '.$ctx->threshold('meta_max').' characters',
                'details' => 'The page has no meta description.',
            ]);
        }
    }
}
