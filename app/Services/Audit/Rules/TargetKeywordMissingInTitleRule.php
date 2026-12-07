<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use App\Services\Content\Keywords;

class TargetKeywordMissingInTitleRule extends AbstractRule
{
    public function code(): string
    {
        return 'TARGET_KEYWORD_MISSING_IN_TITLE';
    }

    public function title(): string
    {
        return 'Target keyword missing in the title';
    }

    public function explanation(): string
    {
        return 'The keyword this page is meant to rank for does not appear in its title.';
    }

    public function whyItMatters(): string
    {
        return 'The title is the strongest on-page signal. A page that does not name its keyword there has a weaker chance to rank for it.';
    }

    public function howToFix(): array
    {
        return [
            'Rewrite the title so it contains the target keyword, ideally near the start.',
            'Keep it natural and within the recommended length.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_title_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $project = Keywords::projectKeywords($ctx->project->settings);
        foreach ($ctx->indexablePages()->orderBy('id')->cursor() as $page) {
            $keyword = Keywords::forPage($page->target_keyword, $page->url, $project);
            if ($keyword !== null && ! Keywords::appearsIn($keyword, $page->title)) {
                yield $this->forPage($page, [
                    'current' => $this->clip($page->title ?? '(no title)', 200), 'expected' => 'contains "'.$keyword.'"',
                    'details' => 'The target keyword "'.$keyword.'" is not in the title.', 'keyword' => $keyword,
                ]);
            }
        }
    }
}
