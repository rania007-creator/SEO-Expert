<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tracked keywords whose average position moved by at least `ranking_change_positions` between the last 7 days with ranking data and the
 * 7 days before. Keywords with fewer than `ranking_min_impressions` impressions in those 14 days are ignored (tiny volumes jump around).
 * One alert lists the keywords; RankingDropRule reports losses, RankingGainRule gains.
 */
abstract class RankingMoveRule implements AlertRule
{
    /** +1: losses (position number grows), -1: gains */
    abstract protected function direction(): int;

    abstract protected function severity(): AlertSeverity;

    /**
     * @param  list<array{keyword: string, from: float, to: float}>  $moves
     * @return array{0: string, 1: string}
     */
    abstract protected function describe(array $moves): array;

    public function evaluate(Project $project): array
    {
        $last = DB::table('keyword_rankings')->where('project_id', $project->id)->max('date');
        if ($last === null) {
            return [];
        }
        $end = CarbonImmutable::parse((string) $last);
        $mid = $end->subDays(6);
        $start = $end->subDays(13);
        $rows = DB::table('keyword_rankings as r')->join('keywords as k', 'k.id', '=', 'r.keyword_id')
            ->where('r.project_id', $project->id)->where('k.is_tracked', true)->whereBetween('r.date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('r.keyword_id')
            ->selectRaw('r.keyword_id, MIN(k.keyword) AS keyword, SUM(r.impressions) AS impressions,
                AVG(CASE WHEN r.date >= ? THEN r.position END) AS now_pos, AVG(CASE WHEN r.date < ? THEN r.position END) AS before_pos', [$mid->toDateString(), $mid->toDateString()])
            ->get();

        $threshold = (float) config('seo.alerts.ranking_change_positions', 5);
        $minImpr = (int) config('seo.alerts.ranking_min_impressions', 50);
        $moves = [];
        foreach ($rows as $r) {
            if ($r->now_pos === null || $r->before_pos === null || (int) $r->impressions < $minImpr) {
                continue;
            }
            $delta = ((float) $r->now_pos - (float) $r->before_pos) * $this->direction();
            if ($delta >= $threshold) {
                $moves[] = ['keyword' => (string) $r->keyword, 'from' => round((float) $r->before_pos, 1), 'to' => round((float) $r->now_pos, 1), 'id' => (int) $r->keyword_id];
            }
        }
        if ($moves === []) {
            return [];
        }
        usort($moves, fn ($a, $b) => abs($b['to'] - $b['from']) <=> abs($a['to'] - $a['from']));
        [$title, $message] = $this->describe(array_slice($moves, 0, 5));

        return [new AlertFinding('keywords', $this->severity(), $title, $message, ['count' => count($moves), 'keywords' => array_slice($moves, 0, 50), 'week_end' => $end->toDateString()], $end->toDateString())];
    }

    /** @param list<array{keyword: string, from: float, to: float}> $moves */
    protected function list(array $moves): string
    {
        return implode(', ', array_map(fn ($m) => '"'.$m['keyword'].'" '.$m['from'].' → '.$m['to'], $moves));
    }
}
