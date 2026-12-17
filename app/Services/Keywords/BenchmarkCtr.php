<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/** The benchmark click-through rate by position (guide §6.4): a tunable assumption in config('seo.opportunity.benchmark_ctr'), not measured data. */
final class BenchmarkCtr
{
    /** Positions are rounded to the nearest whole position (3.9 counts as 4); below 1 counts as 1; past the curve the "beyond" rate applies. */
    public static function at(float $position): float
    {
        $curve = (array) config('seo.opportunity.benchmark_ctr');
        $rank = max(1, (int) round($position));

        return (float) ($curve[$rank] ?? config('seo.opportunity.benchmark_ctr_beyond'));
    }
}
