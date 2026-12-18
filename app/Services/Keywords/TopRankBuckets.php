<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/** Counts of keywords per position band and per movement (M6.4). Rows: ['position' => ?float, 'previous_position' => ?float]. A move of at least 0.5 positions counts as improving / declining. */
final class TopRankBuckets
{
    public const MOVE = 0.5;

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{ranking: int, top3: int, top10: int, top20: int, improving: int, declining: int}
     */
    public static function count(array $rows): array
    {
        $c = ['ranking' => 0, 'top3' => 0, 'top10' => 0, 'top20' => 0, 'improving' => 0, 'declining' => 0];
        foreach ($rows as $r) {
            $p = $r['position'] ?? null;
            if ($p === null) {
                continue;
            }
            $c['ranking']++;
            $c['top3'] += $p <= 3 ? 1 : 0;
            $c['top10'] += $p <= 10 ? 1 : 0;
            $c['top20'] += $p <= 20 ? 1 : 0;
            $prev = $r['previous_position'] ?? null;
            if ($prev !== null) {
                $c['improving'] += ($prev - $p) >= self::MOVE ? 1 : 0;
                $c['declining'] += ($p - $prev) >= self::MOVE ? 1 : 0;
            }
        }

        return $c;
    }
}
