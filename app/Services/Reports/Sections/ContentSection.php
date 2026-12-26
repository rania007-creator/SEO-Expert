<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Enums\IssueGroup;
use App\Services\Reports\ReportContext;

class ContentSection extends AbstractSection
{
    public function key(): string
    {
        return 'content';
    }

    public function label(): string
    {
        return __('Content performance');
    }

    public function build(ReportContext $ctx): array
    {
        $pages = $this->topSearch($ctx, 'pages', 50);
        $weak = array_values(array_filter($pages, fn ($r) => $r['impressions'] >= 100));
        usort($weak, fn ($a, $b) => $a['ctr'] <=> $b['ctr'] ?: $b['impressions'] <=> $a['impressions']);

        return $this->issueRows($ctx, IssueGroup::Content) + [
            'best_pages' => array_slice($pages, 0, 10),
            'weak_pages' => array_slice($weak, 0, 10),
        ];
    }
}
