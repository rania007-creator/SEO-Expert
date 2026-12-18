<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/**
 * Declining and rising keywords (M6.4): the last window against the window before it.
 * Declining: clicks fell by at least decline_pct (needs trend_min_clicks clicks before) OR the average position got worse by at least
 * decline_pct (relative; needs min_impressions before). Rising: impressions grew by at least rising_pct and are at least min_impressions
 * now; a keyword with no previous impressions counts as new. Equal values, zero previous clicks and tiny volumes never trigger.
 * Input rows: query, url, position, previous_position, clicks, impressions, previous_clicks, previous_impressions.
 */
final class TrendAnalyzer
{
    public function __construct(private Thresholds $t) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function detect(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $declining = $this->declining($r);
            if ($declining !== null) {
                $out[] = $declining;
            }
            $rising = $this->rising($r);
            if ($rising !== null) {
                $out[] = $rising;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $r @return array<string, mixed>|null */
    public function declining(array $r): ?array
    {
        $pct = $this->t->float('decline_pct');
        $prevClicks = (int) $r['previous_clicks'];
        $clicks = (int) $r['clicks'];
        $dropClicks = $prevClicks >= $this->t->int('trend_min_clicks') && $prevClicks > 0 && ($prevClicks - $clicks) / $prevClicks * 100 >= $pct;

        $pos = $r['position'] ?? null;
        $prevPos = $r['previous_position'] ?? null;
        $worsePos = $pos !== null && $prevPos !== null && $prevPos > 0
            && (int) $r['previous_impressions'] >= $this->t->int('min_impressions') && ($pos - $prevPos) / $prevPos * 100 >= $pct;

        if (! $dropClicks && ! $worsePos) {
            return null;
        }
        $lost = max(0, $prevClicks - $clicks);

        return [
            'type' => 'declining', 'query' => $r['query'], 'url' => $r['url'], 'gain' => (float) $lost,
            'evidence' => sprintf('Clicks went from %d to %d%s and the average position from %s to %s against the previous %d days.',
                $prevClicks, $clicks, $prevClicks > 0 ? sprintf(' (%+.0f%%)', ($clicks - $prevClicks) / $prevClicks * 100) : '',
                $prevPos === null ? 'n/a' : sprintf('%.1f', $prevPos), $pos === null ? 'n/a' : sprintf('%.1f', $pos), $this->t->int('window_days')),
            'action' => 'Refresh the content, check for a new competitor result and for a technical change on the page.',
            'metrics' => ['clicks' => $clicks, 'previous_clicks' => $prevClicks, 'position' => $pos === null ? null : round($pos, 2), 'previous_position' => $prevPos === null ? null : round($prevPos, 2)],
        ];
    }

    /** @param array<string, mixed> $r @return array<string, mixed>|null */
    public function rising(array $r): ?array
    {
        $impr = (int) $r['impressions'];
        $prev = (int) $r['previous_impressions'];
        if ($impr < $this->t->int('min_impressions') || $impr <= $prev) {
            return null;
        }
        if ($prev > 0 && ($impr - $prev) / $prev * 100 < $this->t->float('rising_pct')) {
            return null;
        }
        $pos = $r['position'] ?? null;
        $gain = $pos === null ? 0.0 : ($impr - $prev) * BenchmarkCtr::at($pos);

        return [
            'type' => 'rising', 'query' => $r['query'], 'url' => $r['url'], 'gain' => $gain,
            'evidence' => $prev === 0
                ? sprintf('New in this period: %s impressions and none in the previous %d days. Demand is appearing before clicks follow.', number_format($impr), $this->t->int('window_days'))
                : sprintf('Impressions grew %.0f%% (%s to %s) against the previous %d days. Demand is growing before clicks follow.', ($impr - $prev) / $prev * 100, number_format($prev), number_format($impr), $this->t->int('window_days')),
            'action' => 'Support the trend with a dedicated section on the page and fresh internal links to it.',
            'metrics' => ['impressions' => $impr, 'previous_impressions' => $prev, 'position' => $pos === null ? null : round($pos, 2)],
        ];
    }
}
