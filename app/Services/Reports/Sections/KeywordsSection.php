<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Services\Keywords\KeywordExplorer;
use App\Services\Reports\ReportContext;
use App\Services\Reports\SvgChart;

class KeywordsSection extends AbstractSection
{
    public function key(): string
    {
        return 'keywords';
    }

    public function label(): string
    {
        return __('Keyword performance');
    }

    public function build(ReportContext $ctx): array
    {
        $k = $ctx->keywords();
        $overview = app(KeywordExplorer::class)->overview($ctx->project, 28);
        $dist = [$k['top3'], max(0, $k['top10'] - $k['top3']), max(0, $k['top20'] - $k['top10']), max(0, $k['ranking'] - $k['top20'])];

        return $k + [
            'movers' => $overview['movers'],
            'top_queries' => $this->topSearch($ctx, 'queries', $ctx->topN),
            'chart' => $k['ranking'] > 0 ? SvgChart::dataUri(SvgChart::bars([__('Top 3'), '4–10', '11–20', '21+'], $dist, '#2F6FED', 640, 160)) : null,
        ];
    }
}
