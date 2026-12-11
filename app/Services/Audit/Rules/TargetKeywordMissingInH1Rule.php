<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use App\Services\Content\Keywords;

class TargetKeywordMissingInH1Rule extends AbstractRule
{
    public function code(): string
    {
        return 'TARGET_KEYWORD_MISSING_IN_H1';
    }

    public function title(): string
    {
        return 'Target keyword missing in the H1';
    }

    public function explanation(): string
    {
        return 'The keyword this page is meant to rank for does not appear in its main heading.';
    }

    public function whyItMatters(): string
    {
        return 'The H1 is the headline visitors read first. Naming the keyword there confirms the topic of the page.';
    }

    public function howToFix(): array
    {
        return [
            'Rewrite the H1 so it contains the target keyword in a natural way.',
        ];
    }

    public function actionHint(): string
    {
        return 'heading_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $project = Keywords::projectKeywords($ctx->project->settings);
        foreach ($ctx->indexablePages()->addSelect('h1')->orderBy('id')->cursor() as $page) {
            $keyword = Keywords::forPage($page->target_keyword, $page->url, $project);
            if ($keyword !== null && ! Keywords::appearsIn($keyword, implode(' ', (array) $page->h1))) {
                yield $this->forPage($page, [
                    'current' => $this->clip(implode(' | ', (array) $page->h1) ?: '(no H1)', 200), 'expected' => 'contains "'.$keyword.'"',
                    'details' => 'The target keyword "'.$keyword.'" is not in the H1.', 'keyword' => $keyword,
                ]);
            }
        }
    }
}
