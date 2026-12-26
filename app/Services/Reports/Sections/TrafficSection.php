<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Services\Reports\ReportContext;
use App\Services\Reports\SvgChart;

class TrafficSection extends AbstractSection
{
    public function key(): string
    {
        return 'traffic';
    }

    public function label(): string
    {
        return __('Organic traffic');
    }

    public function build(ReportContext $ctx): array
    {
        $p = $ctx->performance();
        $daily = $p['daily'] ?? [];

        return [
            'available' => $ctx->hasSearch(),
            'current' => $p['current'], 'previous' => $p['previous'], 'deltas' => $p['deltas'],
            'previous_from' => $p['previous_from'], 'previous_to' => $p['previous_to'],
            'chart' => $ctx->hasSearch() ? SvgChart::dataUri(SvgChart::line(array_column($daily, 'date'), array_column($daily, 'clicks'))) : null,
            'top_pages' => $this->topSearch($ctx, 'pages', $ctx->topN),
        ];
    }
}
