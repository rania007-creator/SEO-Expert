<?php

declare(strict_types=1);

namespace Tests\Unit\Keywords;

use App\Services\Keywords\BenchmarkCtr;
use App\Services\Keywords\CannibalizationDetector;
use App\Services\Keywords\CsvKeywordParser;
use App\Services\Keywords\LowCtrDetector;
use App\Services\Keywords\OpportunityScorer;
use App\Services\Keywords\QuickWinDetector;
use App\Services\Keywords\Thresholds;
use App\Services\Keywords\TopRankBuckets;
use App\Services\Keywords\TrendAnalyzer;
use Tests\TestCase;

/** M6.4 / M6.5 / M6.2: pure detectors, scorer and CSV parser with hand-built data (no database). */
class DetectorsTest extends TestCase
{
    private function t(): Thresholds
    {
        return new Thresholds([
            'quick_win_min_position' => 4, 'quick_win_max_position' => 15, 'quick_win_target_position' => 3, 'min_impressions' => 50, 'low_ctr_ratio' => 0.5, 'low_ctr_max_position' => 10,
            'decline_pct' => 20, 'rising_pct' => 20, 'trend_min_clicks' => 5, 'cannibalization_min_pages' => 2, 'cannibalization_min_impressions' => 30, 'cannibalization_dominant_share' => 0.7, 'window_days' => 28,
        ]);
    }

    private function row(array $o = []): array
    {
        return $o + ['query' => 'kw', 'url' => 'https://x.test/', 'position' => 8.0, 'previous_position' => 8.0, 'clicks' => 10, 'impressions' => 1000, 'previous_clicks' => 10, 'previous_impressions' => 1000];
    }

    public function test_benchmark_curve_rounds_positions_and_uses_the_beyond_rate(): void
    {
        $this->assertSame(0.28, BenchmarkCtr::at(1.0));
        $this->assertSame(0.28, BenchmarkCtr::at(0.2));
        $this->assertSame(0.08, BenchmarkCtr::at(3.9));    // rounds to 4
        $this->assertSame(0.025, BenchmarkCtr::at(10.4));
        $this->assertSame(0.01, BenchmarkCtr::at(10.6));
    }

    public function test_quick_win_position_and_impression_boundaries(): void
    {
        $d = new QuickWinDetector($this->t());
        foreach ([[3.9, 0], [4.0, 1], [15.0, 1], [15.1, 0]] as [$pos, $expected]) {
            $this->assertCount($expected, $d->detect([$this->row(['position' => $pos])]), "position {$pos}");
        }
        $this->assertCount(0, $d->detect([$this->row(['impressions' => 49])]));
        $this->assertCount(1, $d->detect([$this->row(['impressions' => 50])]));
        $this->assertCount(0, $d->detect([$this->row(['position' => null])]));
    }

    public function test_quick_win_gain_uses_the_benchmark_at_the_target_position_and_is_never_negative(): void
    {
        $d = new QuickWinDetector($this->t());
        $this->assertEqualsWithDelta(82.88, $d->detect([$this->row(['clicks' => 28, 'impressions' => 1008])])[0]['gain'], 0.001);   // 1008 × 0.11 − 28
        $this->assertSame(0.0, $d->detect([$this->row(['clicks' => 500, 'impressions' => 1000])])[0]['gain']);
    }

    public function test_low_ctr_threshold_and_first_page_only(): void
    {
        $d = new LowCtrDetector($this->t());
        // position 2: benchmark 0.15, limit 0.075
        $this->assertCount(1, $d->detect([$this->row(['position' => 2.0, 'clicks' => 74, 'impressions' => 1000])]));
        $this->assertCount(0, $d->detect([$this->row(['position' => 2.0, 'clicks' => 75, 'impressions' => 1000])]));
        $this->assertCount(0, $d->detect([$this->row(['position' => 11.0, 'clicks' => 0, 'impressions' => 1000])]));   // not on page one
        $this->assertCount(0, $d->detect([$this->row(['position' => 2.0, 'clicks' => 0, 'impressions' => 49])]));
    }

    public function test_trend_declining_boundaries_and_noise_rules(): void
    {
        $a = new TrendAnalyzer($this->t());
        $this->assertNotNull($a->declining($this->row(['previous_clicks' => 100, 'clicks' => 80])));      // exactly -20%
        $this->assertNull($a->declining($this->row(['previous_clicks' => 100, 'clicks' => 81])));
        $this->assertNull($a->declining($this->row(['previous_clicks' => 4, 'clicks' => 0])));            // tiny volume
        $this->assertNull($a->declining($this->row(['previous_clicks' => 0, 'clicks' => 0])));            // zero previous
        $this->assertNull($a->declining($this->row()));                                                   // equal
        $this->assertNotNull($a->declining($this->row(['previous_position' => 10.0, 'position' => 12.0]))); // position 20% worse
        $this->assertNull($a->declining($this->row(['previous_position' => 10.0, 'position' => 11.9])));
        $this->assertNull($a->declining($this->row(['previous_position' => 10.0, 'position' => 12.0, 'previous_impressions' => 10])));
    }

    public function test_trend_rising_including_new_keywords(): void
    {
        $a = new TrendAnalyzer($this->t());
        $this->assertNotNull($a->rising($this->row(['previous_impressions' => 100, 'impressions' => 120])));   // exactly +20%
        $this->assertNull($a->rising($this->row(['previous_impressions' => 100, 'impressions' => 119])));
        $this->assertNull($a->rising($this->row(['previous_impressions' => 100, 'impressions' => 100])));
        $this->assertNull($a->rising($this->row(['previous_impressions' => 10, 'impressions' => 49])));       // below min impressions
        $this->assertStringContainsString('New in this period', $a->rising($this->row(['previous_impressions' => 0, 'impressions' => 60]))['evidence']);
    }

    public function test_cannibalization_needs_two_urls_and_no_dominant_one(): void
    {
        $d = new CannibalizationDetector($this->t());
        $url = fn (string $u, int $impr) => ['url' => $u, 'position' => 5.0, 'clicks' => 3, 'impressions' => $impr];
        $this->assertCount(1, $d->detect([['query' => 'q', 'urls' => [$url('a', 100), $url('b', 100)]]]));
        $this->assertCount(0, $d->detect([['query' => 'q', 'urls' => [$url('a', 71), $url('b', 29)]]]));          // 71% dominant, second URL also below the minimum
        $this->assertCount(0, $d->detect([['query' => 'q', 'urls' => [$url('a', 700), $url('b', 300)]]]));        // 70% = dominant
        $this->assertCount(1, $d->detect([['query' => 'q', 'urls' => [$url('a', 690), $url('b', 310)]]]));
        $this->assertCount(0, $d->detect([['query' => 'q', 'urls' => [$url('a', 100), $url('b', 29)]]]));         // second URL under the minimum
        $found = $d->detect([['query' => 'q', 'urls' => [$url('a', 100), $url('b', 100)]]])[0];
        $this->assertStringContainsString('Potential cannibalization only', $found['evidence']);
        $this->assertStringContainsString('a', $found['evidence']);
    }

    public function test_top_rank_buckets(): void
    {
        $c = TopRankBuckets::count([
            ['position' => 1.0, 'previous_position' => 2.0], ['position' => 3.0, 'previous_position' => 3.4], ['position' => 10.0, 'previous_position' => 9.0],
            ['position' => 20.0, 'previous_position' => null], ['position' => 25.0, 'previous_position' => 30.0], ['position' => null, 'previous_position' => 5.0],
        ]);
        $this->assertSame(['ranking' => 5, 'top3' => 2, 'top10' => 3, 'top20' => 4, 'improving' => 2, 'declining' => 1], $c);
    }

    public function test_scorer_matches_hand_calculation(): void
    {
        $s = new OpportunityScorer;
        $this->assertSame(0, $s->impact(0));
        $this->assertSame(67, $s->impact(100));        // 100 × log10(101) / log10(1001)
        $this->assertSame(100, $s->impact(1000));
        $this->assertSame(100, $s->impact(50000));     // capped
        $this->assertEqualsWithDelta(0.65, $s->confidence(false), 0.0001);
        $this->assertEqualsWithDelta(0.85, $s->confidence(true), 0.0001);
        $this->assertSame(26, $s->score('quick_win', 100, false));   // 67 × 0.65 × 0.6
        $this->assertSame(34, $s->score('quick_win', 100, true));    // 67 × 0.85 × 0.6
        $this->assertSame(85, $s->score('low_ctr', 1000, true));     // 100 × 0.85 × 1.0
        $this->assertSame('high', $s->priority(70));
        $this->assertSame('medium', $s->priority(69));
        $this->assertSame('medium', $s->priority(40));
        $this->assertSame('low', $s->priority(39));
    }

    public function test_csv_parser_validates_merges_and_caps(): void
    {
        $r = CsvKeywordParser::parse("keyword,url,tags\nRunning Shoes,https://x.test/a,Shoes;sale\nrunning  shoes,,extra\n,https://x.test,\nbad url,ftp://x.test,\n=cmd|' /C calc'!A0\nüber uns\n");
        $this->assertSame(['Running Shoes', "=cmd|' /C calc'!A0", 'über uns'], array_column($r['rows'], 'keyword'));
        $this->assertSame(['shoes', 'sale', 'extra'], $r['rows'][0]['tags']);
        $this->assertSame('https://x.test/a', $r['rows'][0]['url']);
        $this->assertSame(1, $r['duplicates']);
        $this->assertSame(2, $r['invalid']);
        $this->expectException(\InvalidArgumentException::class);
        CsvKeywordParser::parse(str_repeat("kw\n", 1001));
    }

    public function test_csv_parser_rejects_empty_and_oversized_input(): void
    {
        foreach (["keyword\n", "   \n\n", str_repeat('a', 1024 * 1024 + 1)] as $text) {
            try {
                CsvKeywordParser::parse($text);
                $this->fail('expected an exception');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
