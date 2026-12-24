<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\MetricSnapshot;
use App\Models\Project;
use Carbon\CarbonImmutable;

/**
 * Clicks of the last 7 days with data against the mean of the `baseline_weeks` weeks before (from metric_snapshots). An alert needs all three:
 * the drop is larger than `traffic_drop_pct` %, larger than `traffic_sigma` standard deviations of the normal weekly variation, and the
 * baseline has at least `min_clicks_for_alert` clicks a week. Missing days (no Search Console data) mean "not enough data": no alert.
 */
class TrafficDropRule implements AlertRule
{
    public function type(): AlertType
    {
        return AlertType::TrafficDrop;
    }

    public function evaluate(Project $project): array
    {
        $last = MetricSnapshot::query()->where('project_id', $project->id)->whereNotNull('clicks')->max('date');
        if ($last === null) {
            return [];
        }
        $end = CarbonImmutable::parse((string) $last)->startOfDay();
        $weeks = max(1, (int) config('seo.alerts.baseline_weeks', 4));
        $clicks = MetricSnapshot::query()->where('project_id', $project->id)->whereNotNull('clicks')
            ->whereBetween('date', [$end->subDays(7 * ($weeks + 1) - 1)->toDateString(), $end->toDateString()])
            ->get(['date', 'clicks'])->mapWithKeys(fn (MetricSnapshot $s) => [$s->date->toDateString() => (int) $s->clicks]);

        $sums = [];
        for ($w = 0; $w <= $weeks; $w++) {
            $sum = 0;
            for ($d = 0; $d < 7; $d++) {
                $day = $end->subDays(7 * $w + $d)->toDateString();
                if (! $clicks->has($day)) {
                    return [];   // not enough data (first weeks, gaps): never guess
                }
                $sum += $clicks[$day];
            }
            $sums[] = $sum;
        }
        $current = array_shift($sums);
        $r = self::assess($current, $sums);
        if ($r === null) {
            return [];
        }
        $pct = (int) round($r['drop_pct']);

        return [new AlertFinding('traffic', $r['drop_pct'] >= 2 * (float) config('seo.alerts.traffic_drop_pct', 30) ? AlertSeverity::Critical : AlertSeverity::Warning,
            __('Organic clicks dropped by :p%', ['p' => $pct]),
            __('Clicks from Google in the 7 days to :d: :c. The previous :w weeks had :m a week on average (normal variation ±:sd). Check recent changes, the site status and Search Console.',
                ['d' => $end->toDateString(), 'c' => $current, 'w' => count($sums), 'm' => (int) round($r['mean']), 'sd' => (int) round($r['sd'])]),
            ['current' => $current, 'baseline_mean' => round($r['mean'], 1), 'baseline_sd' => round($r['sd'], 1), 'drop_pct' => round($r['drop_pct'], 1), 'week_end' => $end->toDateString(), 'baseline' => $sums],
            $end->toDateString())];
    }

    /**
     * Pure decision (unit-tested with synthetic series).
     *
     * @param  list<int>  $baselineWeeks  weekly click sums before the current week
     * @return array{mean: float, sd: float, drop_pct: float}|null null = no alert
     */
    public static function assess(int $current, array $baselineWeeks): ?array
    {
        if ($baselineWeeks === []) {
            return null;
        }
        $mean = array_sum($baselineWeeks) / count($baselineWeeks);
        if ($mean < (float) config('seo.alerts.min_clicks_for_alert', 50)) {
            return null;
        }
        $sd = sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $baselineWeeks)) / count($baselineWeeks));
        $drop = $mean - $current;
        $pct = $drop / $mean * 100;
        if ($pct <= (float) config('seo.alerts.traffic_drop_pct', 30) || $drop <= (float) config('seo.alerts.traffic_sigma', 2) * $sd) {
            return null;
        }

        return ['mean' => $mean, 'sd' => $sd, 'drop_pct' => $pct];
    }
}
