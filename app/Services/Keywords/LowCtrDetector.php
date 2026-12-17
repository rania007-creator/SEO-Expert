<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/**
 * High impressions, low CTR (M6.4): CTR below low_ctr_ratio × the benchmark CTR of the keyword's position, on page one
 * (position ≤ low_ctr_max_position), with at least min_impressions. Gain = impressions × benchmark − clicks.
 */
final class LowCtrDetector
{
    public function __construct(private Thresholds $t) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function detect(array $rows): array
    {
        $out = [];
        $ratio = $this->t->float('low_ctr_ratio');
        foreach ($rows as $r) {
            $pos = $r['position'] ?? null;
            if ($pos === null || $pos > $this->t->float('low_ctr_max_position') || (int) $r['impressions'] < $this->t->int('min_impressions')) {
                continue;
            }
            $ctr = $r['clicks'] / $r['impressions'];
            $bench = BenchmarkCtr::at($pos);
            if (! ($ctr < $bench * $ratio)) {
                continue;
            }
            $out[] = [
                'type' => 'low_ctr', 'query' => $r['query'], 'url' => $r['url'], 'gain' => max(0.0, $r['impressions'] * $bench - $r['clicks']),
                'evidence' => sprintf('Click-through rate %.1f%% is below %d%% of the %.1f%% benchmark for position %.1f (%s impressions in %d days).',
                    $ctr * 100, (int) round($ratio * 100), $bench * 100, $pos, number_format((int) $r['impressions']), $this->t->int('window_days')),
                'action' => 'Rewrite the title tag and meta description so they promise the answer the searcher wants.',
                'metrics' => ['position' => round($pos, 2), 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'ctr' => round($ctr, 4), 'benchmark_ctr' => $bench],
            ];
        }

        return $out;
    }
}
