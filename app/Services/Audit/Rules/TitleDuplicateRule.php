<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\DuplicateValueRule;

class TitleDuplicateRule extends DuplicateValueRule
{
    public function code(): string
    {
        return 'TITLE_DUPLICATE';
    }

    public function title(): string
    {
        return 'Duplicate page title';
    }

    public function explanation(): string
    {
        return 'Several indexable pages have exactly the same title (ignoring capital letters and extra spaces).';
    }

    public function whyItMatters(): string
    {
        return 'When pages share a title, search engines cannot tell them apart and visitors cannot choose between the results.';
    }

    public function howToFix(): array
    {
        return [
            'Write a unique title for every page that describes what is special about that page.',
            'If the pages really are the same, merge them or point one to the other with a canonical tag.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_title_update';
    }

    protected function column(): string
    {
        return 'title';
    }

    protected function describe(object $page, int $others): array
    {
        return [
            'current' => $this->clip($page->title, 200), 'expected' => 'a title used by this page only',
            'details' => 'The same title is used by '.$others.' other page(s).',
        ];
    }
}
