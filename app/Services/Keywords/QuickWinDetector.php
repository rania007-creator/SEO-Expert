<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/**
 * Quick wins (M6.4): a keyword that already ranks between quick_win_min_position and quick_win_max_position (inclusive, 4 to 15) with
 * at least min_impressions impressions in the window. Estimated gain = impressions × (benchmark CTR at the target position − current CTR), never negative.
 * Input rows: ['query', 'url', 'position' (?float), 'clicks', 'impressions']. Pure: no database.
 */
final class QuickWinDetector
{
    public function __construct(private Thresholds $t) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function detect(array $rows): array
    {
        $min = $this->t->float('quick_win_min_position');
        $max = $this->t->float('quick_win_max_position');
        $target = $this->t->float('quick_win_target_position');
        $out = [];
        foreach ($rows as $r) {
            $pos = $r['position'] ?? null;
            if ($pos === null || $pos < $min || $pos > $max || (int) $r['impressions'] < $this->t->int('min_impressions')) {
                continue;
            }
            $ctr = $r['impressions'] > 0 ? $r['clicks'] / $r['impressions'] : 0.0;
            $gain = max(0.0, $r['impressions'] * BenchmarkCtr::at($target) - $r['clicks']);
            $out[] = [
                'type' => 'quick_win', 'query' => $r['query'], 'url' => $r['url'], 'gain' => $gain,
                'evidence' => sprintf('Average position %.1f with %s impressions in %d days. Moving to position %d would lift the click-through rate from %.1f%% to about %.1f%% (benchmark assumption).',
                    $pos, number_format((int) $r['impressions']), $this->t->int('window_days'), (int) $target, $ctr * 100, BenchmarkCtr::at($target) * 100),
                'action' => 'Strengthen the page: answer the question more completely, add internal links to it and refresh the title.',
                'metrics' => ['position' => round($pos, 2), 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'ctr' => round($ctr, 4), 'target_position' => (int) $target],
            ];
        }

        return $out;
    }
}
