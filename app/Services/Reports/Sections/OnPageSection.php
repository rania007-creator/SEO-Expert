<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Enums\IssueGroup;
use App\Services\Reports\ReportContext;

class OnPageSection extends AbstractSection
{
    public function key(): string
    {
        return 'on_page';
    }

    public function label(): string
    {
        return __('On-page SEO');
    }

    public function build(ReportContext $ctx): array
    {
        return $this->issueRows($ctx, IssueGroup::OnPage);
    }
}
