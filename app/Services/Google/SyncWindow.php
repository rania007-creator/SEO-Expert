<?php

declare(strict_types=1);

namespace App\Services\Google;

use Carbon\CarbonImmutable;

/**
 * Which days a sync fetches (guide M5.7), as pure date arithmetic.
 * First run: the last $backfillDays days. Later runs: from (last imported day - $overlapDays) so late corrections are
 * picked up. Always up to today - $lagDays (Search Console data is about two days late). Split into chunks of $chunkDays.
 */
final class SyncWindow
{
    /**
     * @return list<array{from: string, to: string}> oldest first; empty when there is nothing to fetch
     */
    public static function plan(?CarbonImmutable $syncedThrough, CarbonImmutable $today, int $backfillDays, int $overlapDays, int $chunkDays, int $lagDays, int $maxBackfillDays = 486): array
    {
        $end = $today->startOfDay()->subDays($lagDays);
        $backfillDays = max(1, min($backfillDays, $maxBackfillDays));
        $earliest = $end->subDays($backfillDays - 1);

        $start = $syncedThrough === null ? $earliest : $syncedThrough->startOfDay()->subDays(max(0, $overlapDays));
        if ($start->lt($end->subDays($maxBackfillDays - 1))) {
            $start = $end->subDays($maxBackfillDays - 1);
        }
        if ($start->gt($end)) {
            return [];
        }

        $chunkDays = max(1, $chunkDays);
        $chunks = [];
        for ($from = $start; $from->lte($end); $from = $from->addDays($chunkDays)) {
            $to = $from->addDays($chunkDays - 1);
            $chunks[] = ['from' => $from->toDateString(), 'to' => ($to->gt($end) ? $end : $to)->toDateString()];
        }

        return $chunks;
    }
}
