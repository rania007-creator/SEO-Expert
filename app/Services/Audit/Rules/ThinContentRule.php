<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class ThinContentRule extends AbstractRule
{
    public function code(): string
    {
        return 'THIN_CONTENT';
    }

    public function title(): string
    {
        return 'Thin content';
    }

    public function explanation(): string
    {
        return 'The page has very little text.';
    }

    public function whyItMatters(): string
    {
        return 'Pages with only a few words rarely satisfy a search. Search engines may treat them as low value and rank them poorly.';
    }

    public function howToFix(): array
    {
        return [
            'Add useful, original content that answers the visitor\'s question.',
            'If the page has no purpose of its own, merge it into a stronger page or remove it.',
            'Pages that are meant to stay out of search (noindex) are not reported.',
        ];
    }

    public function actionHint(): string
    {
        return 'content_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $min = (int) $ctx->threshold('thin_words');
        foreach ($ctx->indexablePages()->where('word_count', '<', $min)->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $page->word_count.' words', 'expected' => 'at least '.$min.' words',
                'details' => 'The page has '.$page->word_count.' words; '.$min.' or more are recommended.', 'count' => (int) $page->word_count,
            ]);
        }
    }
}
