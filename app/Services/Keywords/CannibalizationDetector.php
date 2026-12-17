<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/**
 * Potential cannibalization (M6.4): one query for which at least cannibalization_min_pages of our URLs each have at least
 * cannibalization_min_impressions impressions and no URL holds cannibalization_dominant_share or more of the impressions.
 * Always worded as "potential": two URLs can legitimately rank for one query.
 * Input: list of ['query', 'urls' => list<['url','position','clicks','impressions']>]. Gain = what the combined impressions would earn at the best position's benchmark, minus the clicks now.
 */
final class CannibalizationDetector
{
    public function __construct(private Thresholds $t) {}

    /**
     * @param  list<array{query: string, urls: list<array<string, mixed>>}>  $queries
     * @return list<array<string, mixed>>
     */
    public function detect(array $queries): array
    {
        $out = [];
        foreach ($queries as $q) {
            $urls = array_values(array_filter($q['urls'], fn (array $u) => (int) $u['impressions'] >= $this->t->int('cannibalization_min_impressions')));
            if (count($urls) < $this->t->int('cannibalization_min_pages')) {
                continue;
            }
            usort($urls, fn ($a, $b) => $b['impressions'] <=> $a['impressions']);
            $total = array_sum(array_column($urls, 'impressions'));
            if ($total <= 0 || $urls[0]['impressions'] / $total >= $this->t->float('cannibalization_dominant_share')) {
                continue;
            }
            $clicks = (int) array_sum(array_column($urls, 'clicks'));
            $best = min(array_column($urls, 'position'));
            $parts = array_map(fn (array $u) => sprintf('%s (%d%% of impressions, position %.1f)', $u['url'], round($u['impressions'] / $total * 100), $u['position']), array_slice($urls, 0, 3));
            $out[] = [
                'type' => 'cannibalization', 'query' => $q['query'], 'url' => $urls[0]['url'], 'gain' => max(0.0, $total * BenchmarkCtr::at((float) $best) - $clicks),
                'evidence' => sprintf('%d of your URLs rank for this query and none clearly wins: %s. Potential cannibalization only; check whether both pages should exist.', count($urls), implode('; ', $parts)),
                'action' => 'Choose one primary URL for this query, merge or differentiate the other page and point internal links at the primary one.',
                'metrics' => ['urls' => $urls, 'total_impressions' => (int) $total, 'total_clicks' => $clicks],
            ];
        }

        return $out;
    }
}
