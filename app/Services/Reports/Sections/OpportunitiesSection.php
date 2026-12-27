<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Models\Opportunity;
use App\Services\Dashboard\DashboardService;
use App\Services\Reports\ReportContext;

class OpportunitiesSection extends AbstractSection
{
    public function key(): string
    {
        return 'opportunities';
    }

    public function label(): string
    {
        return __('Opportunities');
    }

    public function build(ReportContext $ctx): array
    {
        $base = fn () => Opportunity::query()->where('project_id', $ctx->project->id)->where('status', 'open');
        $labels = ['quick_win' => __('Quick win'), 'low_ctr' => __('Low CTR'), 'declining' => __('Declining'), 'rising' => __('Rising'), 'cannibalization' => __('Cannibalization')];

        return [
            'total' => (int) $base()->count(), 'total_gain' => (int) $base()->sum('gain'),
            'rows' => $base()->orderByDesc('score')->orderByDesc('gain')->orderBy('id')->limit($ctx->topN)->get()
                ->map(fn (Opportunity $o) => ['type' => $labels[$o->type] ?? $o->type, 'query' => (string) $o->query, 'page' => DashboardService::path((string) $o->url), 'gain' => (int) $o->gain, 'score' => (int) $o->score])->all(),
        ];
    }
}
