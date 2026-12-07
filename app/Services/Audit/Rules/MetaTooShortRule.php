<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class MetaTooShortRule extends AbstractRule
{
    public function code(): string
    {
        return 'META_TOO_SHORT';
    }

    public function title(): string
    {
        return 'Meta description too short';
    }

    public function explanation(): string
    {
        return 'The meta description has fewer characters than the recommended minimum.';
    }

    public function whyItMatters(): string
    {
        return 'A very short description does not use the space available to convince visitors to click.';
    }

    public function howToFix(): array
    {
        return [
            'Expand the description so it summarises the page and names the main benefit.',
            'Aim for the recommended length.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_description_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $min = (int) $ctx->threshold('meta_min');
        foreach ($ctx->indexablePages()->whereRaw("TRIM(IFNULL(meta_description, '')) != ''")->whereRaw('CHAR_LENGTH(TRIM(meta_description)) < ?', [$min])->orderBy('id')->cursor() as $page) {
            $length = mb_strlen(trim($page->meta_description));
            yield $this->forPage($page, [
                'current' => $this->clip($page->meta_description, 200), 'expected' => $min.' to '.$ctx->threshold('meta_max').' characters',
                'details' => 'The description has '.$length.' characters; at least '.$min.' are recommended.', 'length' => $length,
            ]);
        }
    }
}
