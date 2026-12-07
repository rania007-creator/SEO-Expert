<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class TitleTooLongRule extends AbstractRule
{
    public function code(): string
    {
        return 'TITLE_TOO_LONG';
    }

    public function title(): string
    {
        return 'Page title too long';
    }

    public function explanation(): string
    {
        return 'The title has more characters than search engines usually show.';
    }

    public function whyItMatters(): string
    {
        return 'Long titles are cut off in search results ("..."), which can hide your keyword or brand and lower the click rate.';
    }

    public function howToFix(): array
    {
        return [
            'Shorten the title so the important words come first.',
            'Remove filler words and repeated keywords.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_title_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $max = (int) $ctx->threshold('title_max');
        foreach ($ctx->indexablePages()->whereRaw('CHAR_LENGTH(TRIM(title)) > ?', [$max])->orderBy('id')->cursor() as $page) {
            $length = mb_strlen(trim($page->title));
            yield $this->forPage($page, [
                'current' => $this->clip($page->title, 200), 'expected' => $ctx->threshold('title_min').' to '.$max.' characters',
                'details' => 'The title has '.$length.' characters; at most '.$max.' are recommended.', 'length' => $length,
            ]);
        }
    }
}
