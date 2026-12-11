<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class TitleTooShortRule extends AbstractRule
{
    public function code(): string
    {
        return 'TITLE_TOO_SHORT';
    }

    public function title(): string
    {
        return 'Page title too short';
    }

    public function explanation(): string
    {
        return 'The title has fewer characters than the recommended minimum.';
    }

    public function whyItMatters(): string
    {
        return 'A very short title wastes the space search results give you and often fails to say what the page is about.';
    }

    public function howToFix(): array
    {
        return [
            'Expand the title to describe the page in more detail.',
            'Add the main keyword and, if it fits, your brand name.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_title_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $min = (int) $ctx->threshold('title_min');
        foreach ($ctx->indexablePages()->whereRaw("TRIM(IFNULL(title, '')) != ''")->whereRaw('CHAR_LENGTH(TRIM(title)) < ?', [$min])->orderBy('id')->cursor() as $page) {
            $length = mb_strlen(trim($page->title));
            yield $this->forPage($page, [
                'current' => $this->clip($page->title, 200), 'expected' => $min.' to '.$ctx->threshold('title_max').' characters',
                'details' => 'The title has '.$length.' characters; at least '.$min.' are recommended.', 'length' => $length,
            ]);
        }
    }
}
