<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\DuplicateValueRule;

class MetaDuplicateRule extends DuplicateValueRule
{
    public function code(): string
    {
        return 'META_DUPLICATE';
    }

    public function title(): string
    {
        return 'Duplicate meta description';
    }

    public function explanation(): string
    {
        return 'Several indexable pages have the same meta description.';
    }

    public function whyItMatters(): string
    {
        return 'Repeated descriptions give search engines no reason to show one page over another and waste the space under your title.';
    }

    public function howToFix(): array
    {
        return [
            'Write a unique description for each page that summarises that page.',
            'Leave out descriptions you cannot make unique only as a last resort; search engines then build one from the page text.',
        ];
    }

    public function actionHint(): string
    {
        return 'meta_description_update';
    }

    protected function column(): string
    {
        return 'meta_description';
    }

    protected function describe(object $page, int $others): array
    {
        return [
            'current' => $this->clip($page->meta_description, 200), 'expected' => 'a description used by this page only',
            'details' => 'The same description is used by '.$others.' other page(s).',
        ];
    }
}
