<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\DuplicateValueRule;

class DuplicateContentRule extends DuplicateValueRule
{
    public function code(): string
    {
        return 'DUPLICATE_CONTENT';
    }

    public function title(): string
    {
        return 'Duplicate content';
    }

    public function explanation(): string
    {
        return 'Several indexable pages carry exactly the same text.';
    }

    public function whyItMatters(): string
    {
        return 'Search engines show only one of the copies and may pick the wrong one. Ranking strength is split between them.';
    }

    public function howToFix(): array
    {
        return [
            'Decide which page should be the original.',
            'Redirect the copies to it (301) or point them to it with a canonical tag.',
            'If the pages must stay, rewrite them so each one is useful on its own.',
        ];
    }

    public function actionHint(): string
    {
        return 'canonical_update';
    }

    protected function column(): string
    {
        return 'content_hash';
    }

    protected function describe(object $page, int $others): array
    {
        return [
            'current' => $others.' identical page(s)', 'expected' => 'unique content',
            'details' => 'The text of this page is identical to the text of '.$others.' other page(s).',
        ];
    }
}
