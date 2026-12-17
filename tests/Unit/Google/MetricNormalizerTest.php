<?php

namespace Tests\Unit\Google;

use App\Services\Google\MetricNormalizer;
use Tests\TestCase;

/** M5.6: normalisation of Google rows, merging, CTR recomputation, edge cases. */
class MetricNormalizerTest extends TestCase
{
    public function test_queries_are_lowercased_trimmed_and_whitespace_collapsed(): void
    {
        $this->assertSame('running shoes', MetricNormalizer::query("  Running \t SHOES\n"));
        $this->assertSame('örtliche laufschuhe 👟', MetricNormalizer::query('ÖRTLICHE   Laufschuhe 👟'));
    }

    public function test_a_very_long_query_is_cut(): void
    {
        $this->assertLessThanOrEqual(MetricNormalizer::MAX_QUERY_LENGTH, mb_strlen(MetricNormalizer::query(str_repeat('abc ', 2000))));
    }

    public function test_invalid_utf8_in_a_query_never_breaks_normalisation(): void
    {
        $this->assertIsString(MetricNormalizer::query("bad \xB1\x31 bytes"));
    }

    public function test_page_urls_use_the_crawler_form_and_unknown_values_are_kept(): void
    {
        $this->assertSame('https://example.com/a/b?x=1', MetricNormalizer::pageUrl('HTTPS://Example.com:443/a/b?x=1#frag'));
        $this->assertSame('not a url', MetricNormalizer::pageUrl(' not a url '));
    }

    public function test_country_is_iso3_upper_case_or_zzz(): void
    {
        $this->assertSame('USA', MetricNormalizer::country('usa'));
        $this->assertSame('ZZZ', MetricNormalizer::country(''));
        $this->assertSame('ZZZ', MetricNormalizer::country('us'));
        $this->assertSame('ZZZ', MetricNormalizer::country('x1y'));
    }

    public function test_device_is_an_enum_value(): void
    {
        $this->assertSame('mobile', MetricNormalizer::device('MOBILE'));
        $this->assertSame('other', MetricNormalizer::device('smart-tv'));
    }

    public function test_dates_accept_google_and_analytics_formats_only_when_real(): void
    {
        $this->assertSame('2026-12-01', MetricNormalizer::date('2026-12-01'));
        $this->assertSame('2026-12-01', MetricNormalizer::date('20261201'));
        $this->assertNull(MetricNormalizer::date('2026-02-30'));
        $this->assertNull(MetricNormalizer::date('yesterday'));
    }

    public function test_search_rows_recompute_ctr_and_merge_keys_that_collapse(): void
    {
        $rows = MetricNormalizer::searchRows(7, [
            ['keys' => ['2026-12-01', 'Shoes', 'https://a.test/', 'usa', 'MOBILE'], 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.99, 'position' => 2.0],
            ['keys' => ['2026-12-01', ' shoes ', 'https://a.test/', 'USA', 'mobile'], 'clicks' => 5, 'impressions' => 300, 'ctr' => 0.0, 'position' => 6.0],
        ], ['date', 'query', 'page', 'country', 'device']);

        $this->assertCount(1, $rows);
        $this->assertSame(15, $rows[0]['clicks']);
        $this->assertSame(400, $rows[0]['impressions']);
        $this->assertEqualsWithDelta(15 / 400, $rows[0]['ctr'], 1e-9);     // recomputed, the 0.99 from Google is ignored
        $this->assertEqualsWithDelta(5.0, $rows[0]['position'], 1e-9);       // impression-weighted: (2*100 + 6*300) / 400 = 5.0
        $this->assertSame(7, $rows[0]['project_id']);
        $this->assertSame(sha1('shoes'), $rows[0]['query_hash']);
    }

    public function test_invalid_rows_are_skipped_not_fatal(): void
    {
        $rows = MetricNormalizer::searchRows(1, [
            ['keys' => ['not-a-date', 'q', 'https://a.test/', 'usa', 'mobile'], 'clicks' => 1, 'impressions' => 1, 'position' => 1.0],
            ['keys' => ['2026-12-01', '', 'https://a.test/', 'usa', 'mobile'], 'clicks' => 1, 'impressions' => 1, 'position' => 1.0],
            ['keys' => ['2026-12-01', 'ok', 'https://a.test/', 'usa', 'mobile'], 'clicks' => -4, 'impressions' => 0, 'position' => 1.0],
        ], ['date', 'query', 'page', 'country', 'device']);

        $this->assertCount(1, $rows);
        $this->assertSame(0, $rows[0]['clicks']);       // negative counts are clamped
        $this->assertSame(0.0, $rows[0]['ctr']);        // no impressions: CTR 0, never a division error
    }

    public function test_appearance_rows_have_no_query_or_page_and_use_the_requested_day(): void
    {
        $rows = MetricNormalizer::searchRows(1, [['keys' => ['FAQ rich results'], 'clicks' => 4, 'impressions' => 40, 'position' => 8.0]], ['searchAppearance'], '2026-12-03');

        $this->assertSame('2026-12-03', $rows[0]['date']);
        $this->assertSame('FAQ rich results', $rows[0]['search_appearance']);
        $this->assertSame('', $rows[0]['query']);
    }

    public function test_analytics_rows_are_typed_and_engagement_is_recomputed(): void
    {
        $rows = MetricNormalizer::analyticsRows(3, 'landing', [
            ['dimensions' => ['20261201', '/a'], 'metrics' => [40.0, 33.0, 25.0, 0.1, 2.0]],
            ['dimensions' => ['bad', '/a'], 'metrics' => [1.0, 1.0, 1.0, 1.0, 1.0]],
            ['dimensions' => ['20261201', ''], 'metrics' => [1.0, 1.0, 1.0, 1.0, 1.0]],
        ]);

        $this->assertCount(1, $rows);
        $this->assertSame('landing', $rows[0]['kind']);
        $this->assertSame(40, $rows[0]['sessions']);
        $this->assertEqualsWithDelta(0.625, $rows[0]['engagement_rate'], 1e-9);
        $this->assertSame(2, $rows[0]['conversions']);
    }
}
