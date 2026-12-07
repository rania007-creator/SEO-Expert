<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class TitleMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'TITLE_MISSING';
    }

    public function title(): string
    {
        return 'Missing page title';
    }

    public function explanation(): string
    {
        return 'The page has no <title> tag, or the tag is empty.';
    }

    public function whyItMatters(): string
    {
        return 'The title is the headline of your page in search results and in the browser tab. Without it, search engines make one up and visitors have no reason to click.';
    }

    public function howToFix(): array
    {
        return [
            'Add a <title> tag inside the <head> of the page.',
            'Describe what the page is about in 30 to 60 characters and put the most important words first.',
            'Give every page its own title.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_title_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->indexablePages()->whereRaw("TRIM(IFNULL(title, '')) = ''")->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => 'no title', 'expected' => $ctx->threshold('title_min').' to '.$ctx->threshold('title_max').' characters',
                'details' => 'The page has no title text.',
            ]);
        }
    }
}
