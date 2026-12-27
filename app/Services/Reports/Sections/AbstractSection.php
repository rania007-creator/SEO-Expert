<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Enums\IssueGroup;
use App\Services\Audit\RuleRegistry;
use App\Services\Dashboard\DashboardService;
use App\Services\Google\SearchExplorer;
use App\Services\Reports\ReportContext;
use Illuminate\Support\Facades\DB;

/** Shared helpers of the section builders: issue rows of an audit group and the top search rows of the period. */
abstract class AbstractSection implements Section
{
    /** @return array{available: bool, total: int, rows: list<array{title: string, severity: string, bucket: string, count: int}>} */
    protected function issueRows(ReportContext $ctx, IssueGroup $group): array
    {
        $crawl = $ctx->crawl();
        if ($crawl === null) {
            return ['available' => false, 'total' => 0, 'rows' => []];
        }
        $registry = app(RuleRegistry::class);
        $base = fn () => DB::table('issues')->where('project_id', $ctx->project->id)->where('crawl_id', $crawl->id)->where('status', 'open')->where('group', $group->value);
        $rows = $base()->selectRaw("rule_code, MIN(FIELD(severity, 'critical', 'high', 'medium', 'low', 'info')) AS rank_, COUNT(*) AS n")
            ->groupBy('rule_code')->orderBy('rank_')->orderByDesc('n')->orderBy('rule_code')->limit($ctx->topN)->get()
            ->map(function ($r) use ($registry) {
                $severity = ['critical', 'high', 'medium', 'low', 'info'][max(0, (int) $r->rank_ - 1)] ?? 'info';

                return [
                    'title' => $registry->has((string) $r->rule_code) ? $registry->get((string) $r->rule_code)->title() : (string) $r->rule_code,
                    'severity' => $severity, 'bucket' => DashboardService::BUCKETS[$severity], 'count' => (int) $r->n,
                ];
            })->all();

        return ['available' => true, 'total' => (int) $base()->count(), 'rows' => $rows];
    }

    /** @return list<array<string, mixed>> */
    protected function topSearch(ReportContext $ctx, string $dim, int $limit = 10, string $sort = 'clicks'): array
    {
        if (! $ctx->hasSearch()) {
            return [];
        }

        return app(SearchExplorer::class)->rows($ctx->project, $dim, $ctx->from->toDateString(), $ctx->to->toDateString(), '', $sort, 'desc', 1, $limit)['rows'];
    }
}
