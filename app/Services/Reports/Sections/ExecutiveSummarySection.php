<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Services\Reports\ReportContext;
use App\Services\Reports\SummaryWriter;

class ExecutiveSummarySection extends AbstractSection
{
    public function key(): string
    {
        return 'executive_summary';
    }

    public function label(): string
    {
        return __('Executive summary');
    }

    public function build(ReportContext $ctx): array
    {
        $p = $ctx->performance();
        $h = $ctx->health();
        $i = $ctx->issues();
        $k = $ctx->keywords();
        $facts = [
            'has_search' => $ctx->hasSearch(), 'has_crawl' => (bool) $h['available'],
            'clicks' => $p['current']['clicks'], 'clicks_change' => $p['deltas']['clicks'], 'impressions' => $p['current']['impressions'],
            'impressions_change' => $p['deltas']['impressions'], 'ctr' => $p['current']['ctr'], 'position' => $p['current']['position'],
            'position_before' => $p['previous']['position'], 'health' => $h['score'], 'health_before' => $h['previous'],
            'critical' => $i['critical'], 'important' => $i['important'], 'ranking' => $k['ranking'], 'top10' => $k['top10'],
            'quick_wins' => count($k['quick_wins']), 'actions_done' => $ctx->actionsDone(),
        ];

        return ['sentences' => SummaryWriter::sentences($facts), 'facts' => $facts];
    }
}
