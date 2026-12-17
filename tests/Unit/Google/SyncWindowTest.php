<?php

namespace Tests\Unit\Google;

use App\Services\Google\SyncWindow;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** M5.7: which days a sync fetches (backfill, overlap, Search Console lag, chunking). */
class SyncWindowTest extends TestCase
{
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-16');
    }

    public function test_first_run_backfills_up_to_today_minus_the_lag_in_chunks(): void
    {
        $chunks = SyncWindow::plan(null, $this->today(), 90, 3, 7, 2);

        $this->assertSame('2026-12-14', end($chunks)['to']);                   // today - 2
        $this->assertSame('2026-09-16', $chunks[0]['from']);                   // 90 days ending 12-14
        $this->assertCount(13, $chunks);                                       // 90 days / 7 = 12.86 -> 13
        $this->assertSame('2026-09-22', $chunks[0]['to']);
        $this->assertSame('2026-09-23', $chunks[1]['from']);                   // chunks are contiguous, never overlapping
    }

    public function test_later_runs_start_overlap_days_before_the_newest_imported_day(): void
    {
        $chunks = SyncWindow::plan(CarbonImmutable::parse('2026-12-10'), $this->today(), 90, 3, 7, 2);

        $this->assertSame([['from' => '2026-12-07', 'to' => '2026-12-13'], ['from' => '2026-12-14', 'to' => '2026-12-14']], $chunks);
    }

    public function test_nothing_to_fetch_when_the_window_is_empty(): void
    {
        $this->assertSame([], SyncWindow::plan(CarbonImmutable::parse('2026-12-30'), $this->today(), 90, 0, 7, 2));
    }

    public function test_backfill_is_capped_at_sixteen_months(): void
    {
        $chunks = SyncWindow::plan(null, $this->today(), 5000, 3, 7, 2, 486);

        $days = (int) CarbonImmutable::parse($chunks[0]['from'])->diffInDays(CarbonImmutable::parse(end($chunks)['to'])) + 1;
        $this->assertSame(486, $days);
    }

    public function test_a_stale_watermark_never_reaches_further_back_than_the_cap(): void
    {
        $chunks = SyncWindow::plan(CarbonImmutable::parse('2020-01-01'), $this->today(), 90, 3, 7, 2, 486);

        $this->assertSame(486, (int) CarbonImmutable::parse($chunks[0]['from'])->diffInDays(CarbonImmutable::parse(end($chunks)['to'])) + 1);
    }
}
