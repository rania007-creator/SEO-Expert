<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Services\Reports\ReportContext;
use App\Services\Reports\SvgChart;

class SeoHealthSection extends AbstractSection
{
    public function key(): string
    {
        return 'seo_health';
    }

    public function label(): string
    {
        return __('SEO health');
    }

    public function build(ReportContext $ctx): array
    {
        $h = $ctx->health();
        $history = $h['history'];

        return $h + ['chart' => count($history) >= 2 ? SvgChart::dataUri(SvgChart::line(array_column($history, 'label'), array_column($history, 'score'), '#1F9D62', 640, 170)) : null];
    }
}
