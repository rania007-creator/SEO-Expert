<?php

namespace Tests\Unit\Audit;

use App\Services\Audit\RuleRegistry;
use App\Services\Audit\Rules\Http5xxRule;
use App\Services\Audit\ScoreCalculator;
use Tests\TestCase;

/** FR-17 (technical + performance parts): the score formula of guide section 6.4 with hand-calculated examples. */
class ScoreCalculatorTest extends TestCase
{
    private function calculator(): ScoreCalculator
    {
        return new ScoreCalculator(app(RuleRegistry::class));
    }

    public function test_the_guide_example_50_pages_5_with_5xx_gives_94(): void
    {
        $result = $this->calculator()->calculate(50, ['HTTP_5XX' => 5]);

        $this->assertSame(94, $result['groups']['technical']);
        $this->assertSame(100, $result['groups']['performance']);
        $this->assertSame(100, $result['groups']['on_page']);
        $this->assertSame(100, $result['groups']['content']);
        // overall = (0.30 x 94 + 0.25 x 100 + 0.20 x 100 + 0.15 x 100) / (0.30 + 0.25 + 0.20 + 0.15) = 98 (authority has no rules yet)
        $this->assertSame(98, $result['overall']);
    }

    public function test_no_issues_scores_100_for_every_group_that_has_rules(): void
    {
        $result = $this->calculator()->calculate(10, []);

        $this->assertSame(100, $result['overall']);
        $this->assertSame(['technical' => 100, 'on_page' => 100, 'content' => 100, 'performance' => 100, 'authority' => null], $result['groups']);
    }

    public function test_a_crawl_without_pages_has_no_score_at_all(): void
    {
        $result = $this->calculator()->calculate(0, ['HTTPS_NOT_USED' => 1]);

        $this->assertNull($result['overall']);
        $this->assertSame([null, null, null, null, null], array_values($result['groups']));
    }

    public function test_every_page_affected_by_several_rules_clamps_at_zero(): void
    {
        // 0.60 + 0.50 + 0.35 + 0.50 > 1: the loss is more than the whole score
        $result = $this->calculator()->calculate(20, ['HTTP_5XX' => 20, 'HTTP_4XX' => 20, 'BROKEN_INTERNAL_LINK' => 20, 'REDIRECT_LOOP' => 20]);

        $this->assertSame(0, $result['groups']['technical']);
        $this->assertSame(100, $result['groups']['performance']);
        $this->assertSame(67, $result['overall']);   // (0.30 x 0 + 0.25 x 100 + 0.20 x 100 + 0.15 x 100) / 0.90
    }

    public function test_a_site_wide_rule_always_counts_as_every_page(): void
    {
        // HTTPS_NOT_USED weighs 0.60 and is site scope: share 1 whatever the page count (even 1 "affected")
        $small = $this->calculator()->calculate(1000, ['HTTPS_NOT_USED' => 1]);
        $this->assertSame(40, $small['groups']['technical']);
    }

    public function test_affected_pages_above_the_page_count_never_push_the_share_over_one(): void
    {
        $result = $this->calculator()->calculate(10, ['SLOW_RESPONSE' => 25]);

        $this->assertSame(70, $result['groups']['performance']);   // 100 x (1 - 0.30 x 1)
    }

    public function test_partial_share_is_proportional_and_rounded(): void
    {
        // 100 x (1 - 0.30 x 1/3) = 90 ; 100 x (1 - 0.08 x 1/3) = 97.33 -> 97
        $this->assertSame(90, $this->calculator()->calculate(30, ['SLOW_RESPONSE' => 10])['groups']['performance']);
        $this->assertSame(97, $this->calculator()->calculate(30, ['DEEP_PAGE' => 10])['groups']['technical']);
    }

    public function test_only_groups_with_registered_rules_are_scored_and_renormalised(): void
    {
        $registry = new RuleRegistry([Http5xxRule::class]);
        $result = (new ScoreCalculator($registry))->calculate(10, ['HTTP_5XX' => 5]);

        $this->assertSame(70, $result['groups']['technical']);
        $this->assertNull($result['groups']['performance']);
        $this->assertSame(70, $result['overall']);   // only the technical group has data
    }

    public function test_every_catalog_rule_is_registered_and_weights_are_between_0_and_1(): void
    {
        $registry = app(RuleRegistry::class);
        foreach (config('seo.rules.catalog') as $code => $entry) {
            $this->assertTrue($registry->has($code), "$code is in the catalog but not registered");
            $this->assertGreaterThanOrEqual(0, $entry['weight']);   // info-level notes weigh nothing
            $this->assertLessThanOrEqual(1, $entry['weight']);
        }
        $this->assertEqualsCanonicalizing(array_keys(config('seo.rules.catalog')), array_keys($registry->all()));
        $this->assertCount(43, $registry->all());   // 21 technical + performance (Module 3), 22 on-page + content (Module 4)
    }

    public function test_the_weights_are_the_values_of_the_guide(): void
    {
        $expected = ['HTTP_5XX' => 0.60, 'HTTP_4XX' => 0.50, 'BROKEN_INTERNAL_LINK' => 0.35, 'REDIRECT_LOOP' => 0.50, 'REDIRECT_CHAIN' => 0.25, 'NOINDEX_UNEXPECTED' => 0.50,
            'BLOCKED_BY_ROBOTS_UNEXPECTED' => 0.45, 'CANONICAL_MISSING' => 0.10, 'CANONICAL_TO_OTHER_URL' => 0.30, 'CANONICAL_TARGET_BROKEN' => 0.40, 'HTTPS_NOT_USED' => 0.60,
            'MIXED_CONTENT' => 0.30, 'ORPHAN_PAGE' => 0.20, 'DEEP_PAGE' => 0.08, 'SITEMAP_MISSING' => 0.15, 'SITEMAP_URL_ERROR' => 0.20, 'ROBOTS_TXT_MISSING' => 0.05,
            'DUPLICATE_URL_PARAMS' => 0.10, 'SLOW_RESPONSE' => 0.30, 'LARGE_HTML' => 0.10, 'TOO_MANY_RESOURCES' => 0.10];

        foreach ($expected as $code => $weight) {
            $this->assertEqualsWithDelta($weight, app(RuleRegistry::class)->get($code)->weight(), 0.0001, $code);
        }
    }
}
