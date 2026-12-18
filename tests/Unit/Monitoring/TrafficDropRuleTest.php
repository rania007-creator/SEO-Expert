<?php

declare(strict_types=1);

namespace Tests\Unit\Monitoring;

use App\Services\Actions\ActionVerifier;
use App\Services\Monitoring\AlertRules\TrafficDropRule;
use Tests\TestCase;

/** Guide M11 unit tests: the traffic-drop decision on synthetic weekly series, and the verification compare-normalizer. */
class TrafficDropRuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.alerts.traffic_drop_pct' => 30, 'seo.alerts.min_clicks_for_alert' => 50, 'seo.alerts.traffic_sigma' => 2]);
    }

    public function test_stable_traffic_raises_nothing(): void
    {
        $this->assertNull(TrafficDropRule::assess(1000, [1010, 990, 1005, 995]));
    }

    public function test_gradual_decline_raises_nothing(): void
    {
        $this->assertNull(TrafficDropRule::assess(820, [1000, 950, 900, 860]));
    }

    public function test_sudden_drop_above_the_threshold_raises_an_alert(): void
    {
        $r = TrafficDropRule::assess(500, [1000, 980, 1020, 1000]);
        $this->assertNotNull($r);
        $this->assertEqualsWithDelta(50.0, $r['drop_pct'], 0.1);
        $this->assertEqualsWithDelta(1000.0, $r['mean'], 0.1);
    }

    public function test_drop_below_the_threshold_raises_nothing(): void
    {
        $this->assertNull(TrafficDropRule::assess(750, [1000, 1000, 1000, 1000]));   // 25 % < 30 %
    }

    public function test_low_volume_site_raises_nothing(): void
    {
        $this->assertNull(TrafficDropRule::assess(5, [40, 42, 38, 40]));   // baseline below min_clicks_for_alert
    }

    public function test_high_variance_raises_nothing_even_after_a_big_drop(): void
    {
        // Mean 1000 with weeks between 300 and 1700: a week at 550 is a 45 % drop but well inside the normal variation (sd ≈ 500).
        $this->assertNull(TrafficDropRule::assess(550, [300, 1700, 400, 1600]));
    }

    public function test_no_baseline_raises_nothing(): void
    {
        $this->assertNull(TrafficDropRule::assess(0, []));
    }

    public function test_the_compare_normalizer_ignores_whitespace_entities_and_case(): void
    {
        $v = app(ActionVerifier::class);
        $this->assertSame($v->norm("Shoes &amp; Boots\n  | Shop"), $v->norm('shoes & boots | shop'));
        $this->assertSame($v->norm("Caf&eacute;\u{00A0}Menu"), $v->norm('café menu'));
        $this->assertNotSame($v->norm('New title'), $v->norm('Old title'));
    }
}
