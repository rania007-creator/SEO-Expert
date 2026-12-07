<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class HeadingSkipRule extends AbstractRule
{
    public function code(): string
    {
        return 'HEADING_SKIP';
    }

    public function title(): string
    {
        return 'Heading level skipped';
    }

    public function explanation(): string
    {
        return 'The headings jump over a level, for example an H2 followed directly by an H4.';
    }

    public function whyItMatters(): string
    {
        return 'Headings form the outline of the page. Skipped levels break that outline for screen readers and make the structure harder for search engines to follow.';
    }

    public function howToFix(): array
    {
        return [
            'Use the levels in order: H1, then H2, then H3.',
            'Change the heading that jumps ahead to the next level, or add the missing level above it.',
        ];
    }

    public function actionHint(): string
    {
        return 'heading_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->indexablePages()->whereNotNull('headings')->addSelect('headings')->orderBy('id')->cursor() as $page) {
            $skip = $this->firstSkip((array) json_decode((string) $page->getRawOriginal('headings'), true));
            if ($skip !== null) {
                yield $this->forPage($page, [
                    'current' => 'H'.$skip['from'].' followed by H'.$skip['to'], 'expected' => 'no skipped level',
                    'details' => 'The heading "'.$this->clip($skip['text'], 120).'" is an H'.$skip['to'].' directly after an H'.$skip['from'].'.',
                ]);
            }
        }
    }

    /**
     * The first heading that is more than one level deeper than the one before it.
     *
     * @param  array<int, array{level?: int, text?: string}>  $headings
     * @return array{from: int, to: int, text: string}|null
     */
    public function firstSkip(array $headings): ?array
    {
        $previous = null;
        foreach ($headings as $heading) {
            $level = (int) ($heading['level'] ?? 0);
            if ($level < 1 || $level > 6) {
                continue;
            }
            if ($previous !== null && $level - $previous > 1) {
                return ['from' => $previous, 'to' => $level, 'text' => (string) ($heading['text'] ?? '')];
            }
            $previous = $level;
        }

        return null;
    }
}
