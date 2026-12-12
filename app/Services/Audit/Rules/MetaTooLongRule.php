<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class MetaTooLongRule extends AbstractRule
{
    public function code(): string
    {
        return 'META_TOO_LONG';
    }

    public function title(): string
    {
        return 'Meta description too long';
    }

    public function explanation(): string
    {
        return 'The meta description has more characters than search engines usually show.';
    }

    public function whyItMatters(): string
    {
        return 'Search engines cut long descriptions off, so the end of your message (often the call to action) is lost.';
    }

    public function howToFix(): array
    {
        return [
            'Shorten the description and put the most important message first.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_description_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $max = (int) $ctx->threshold('meta_max');
        foreach ($ctx->indexablePages()->whereRaw('CHAR_LENGTH(TRIM(meta_description)) > ?', [$max])->orderBy('id')->cursor() as $page) {
            $length = mb_strlen(trim($page->meta_description));
            yield $this->forPage($page, [
                'current' => $this->clip($page->meta_description, 200), 'expected' => $ctx->threshold('meta_min').' to '.$max.' characters',
                'details' => 'The description has '.$length.' characters; at most '.$max.' are recommended.', 'length' => $length,
            ]);
        }
    }
}
