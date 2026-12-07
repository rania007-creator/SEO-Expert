<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class H1MultipleRule extends AbstractRule
{
    public function code(): string
    {
        return 'H1_MULTIPLE';
    }

    public function title(): string
    {
        return 'More than one H1 heading';
    }

    public function explanation(): string
    {
        return 'The page has several main (H1) headings.';
    }

    public function whyItMatters(): string
    {
        return 'More than one H1 blurs the topic of the page. Search engines cope with it, but one clear main heading is the safest choice.';
    }

    public function howToFix(): array
    {
        return [
            'Keep one H1 for the main topic.',
            'Turn the other H1 headings into H2 or H3 headings.',
        ];
    }

    public function actionHint(): string
    {
        return 'heading_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $max = (int) $ctx->threshold('max_h1');
        foreach ($ctx->indexablePages()->where('h1_count', '>', $max)->addSelect('h1')->orderBy('id')->cursor() as $page) {
            yield $this->forPage($page, [
                'current' => $page->h1_count.' H1 headings', 'expected' => (string) $max,
                'details' => 'The page has '.$page->h1_count.' H1 headings.',
                'headings' => array_map(fn ($h) => $this->clip((string) $h, 150), array_slice((array) json_decode((string) $page->getRawOriginal('h1'), true), 0, 5)),
            ]);
        }
    }
}
