<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class LowReadabilityRule extends AbstractRule
{
    public function code(): string
    {
        return 'LOW_READABILITY';
    }

    public function title(): string
    {
        return 'Hard to read text';
    }

    public function explanation(): string
    {
        return 'The text is difficult to read (Flesch Reading Ease score is low). Checked for English pages only.';
    }

    public function whyItMatters(): string
    {
        return 'Long sentences and long words make a page harder to understand, so visitors leave sooner.';
    }

    public function howToFix(): array
    {
        return [
            'Use shorter sentences and simpler words.',
            'Split long paragraphs and add subheadings.',
        ];
    }

    public function actionHint(): string
    {
        return 'content_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $min = (int) $ctx->threshold('min_readability');
        foreach ($ctx->indexablePages()->whereNotNull('readability')->where('readability', '<', $min)->orderBy('id')->cursor() as $page) {
            $score = (int) $page->getRawOriginal('readability');
            yield $this->forPage($page, [
                'current' => 'Reading ease '.$score, 'expected' => $min.' or higher',
                'details' => 'The Flesch Reading Ease score is '.$score.' (60 to 70 is plain English, below '.$min.' is very difficult).',
            ]);
        }
    }
}
