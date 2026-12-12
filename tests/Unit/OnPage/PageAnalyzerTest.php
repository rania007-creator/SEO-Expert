<?php

namespace Tests\Unit\OnPage;

use App\Models\Crawl;
use App\Services\Audit\Recommendations;
use App\Services\Audit\RuleRegistry;
use App\Services\OnPage\PageAnalyzer;
use App\Services\OnPage\SiteContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAuditData;
use Tests\TestCase;

class PageAnalyzerTest extends TestCase
{
    use BuildsAuditData, RefreshDatabase;

    private function site(Crawl $crawl, array $override = []): SiteContext
    {
        $site = SiteContext::build($crawl);

        return new SiteContext($crawl, $crawl->project, $site->thresholds, $override['median'] ?? $site->medianWords, $override['titles'] ?? $site->duplicateTitles,
            $override['meta'] ?? $site->duplicateMeta, $override['content'] ?? $site->duplicateContent, $override['keywords'] ?? $site->projectKeywords);
    }

    private function check(array $checks, string $key): array
    {
        foreach ($checks as $check) {
            if ($check['key'] === $key) {
                return $check;
            }
        }
        $this->fail("check $key not found");
    }

    private const NO_IMAGES = ['images' => 0, 'missing_alt' => 0, 'no_dimensions' => 0];

    public function test_the_checklist_has_at_least_fifteen_checks_with_every_field(): void
    {
        $crawl = $this->completedCrawl();
        $page = $this->addPage($crawl, '/x');
        $checks = app(PageAnalyzer::class)->checklist($page, $this->site($crawl), self::NO_IMAGES);

        $this->assertGreaterThanOrEqual(15, count($checks));
        foreach ($checks as $check) {
            $this->assertContains($check['status'], ['pass', 'warn', 'fail', 'na']);
            foreach (['key', 'label', 'value', 'expected', 'explanation'] as $field) {
                $this->assertNotSame('', (string) $check[$field], "{$check['key']} has an empty $field");
            }
            $this->assertGreaterThan(0, $check['weight'], $check['key']);
        }
        // every checklist key has a configured weight
        foreach ($checks as $check) {
            $this->assertArrayHasKey($check['key'], config('seo.onpage.check_weights'));
        }
    }

    public function test_a_clean_page_scores_high_and_a_poor_page_scores_low(): void
    {
        $analyzer = app(PageAnalyzer::class);
        $crawl = $this->completedCrawl();
        $good = $this->addPage($crawl, '/good', ['word_count' => 800, 'readability' => 60, 'headings' => [['level' => 1, 'text' => 'A'], ['level' => 2, 'text' => 'B']], 'canonical_url' => $crawl->project->base_url.'/good',
            'outbound_internal' => 4, 'outbound_external' => 1]);
        $bad = $this->addPage($crawl, '/bad', ['title' => null, 'meta_description' => null, 'h1_count' => 0, 'h1' => [], 'word_count' => 20, 'has_viewport' => false, 'is_indexable' => false,
            'inbound_links' => 0, 'schema_types' => [], 'headings' => null, 'canonical_url' => 'https://elsewhere.test/']);
        $site = $this->site($crawl);

        $goodScore = $analyzer->score($analyzer->checklist($good, $site, self::NO_IMAGES));
        $badScore = $analyzer->score($analyzer->checklist($bad, $site, self::NO_IMAGES));

        $this->assertGreaterThanOrEqual(90, $goodScore);
        $this->assertLessThanOrEqual(25, $badScore);
    }

    public function test_score_is_the_weighted_share_with_half_credit_for_warnings_and_not_applicable_left_out(): void
    {
        $analyzer = app(PageAnalyzer::class);

        $this->assertSame(100, $analyzer->score([['status' => 'pass', 'weight' => 5], ['status' => 'na', 'weight' => 50]]));
        $this->assertSame(0, $analyzer->score([['status' => 'fail', 'weight' => 5]]));
        $this->assertSame(50, $analyzer->score([['status' => 'warn', 'weight' => 10]]));
        // (10 + 5 x 0.5 + 0) / 20 = 62.5 -> 63
        $this->assertSame(63, $analyzer->score([['status' => 'pass', 'weight' => 10], ['status' => 'warn', 'weight' => 5], ['status' => 'fail', 'weight' => 5]]));
        $this->assertNull($analyzer->score([]));
        $this->assertNull($analyzer->score([['status' => 'na', 'weight' => 3]]));
    }

    public function test_title_description_and_h1_checks_follow_the_boundaries(): void
    {
        $analyzer = app(PageAnalyzer::class);
        $crawl = $this->completedCrawl();
        $site = $this->site($crawl);
        $run = fn (array $attributes, string $key) => $this->check($analyzer->checklist($this->addPage($crawl, '/p'.mt_rand(), $attributes), $site, self::NO_IMAGES), $key)['status'];

        $this->assertSame('warn', $run(['title' => str_repeat('a', 29)], 'title_length'));
        $this->assertSame('pass', $run(['title' => str_repeat('a', 30)], 'title_length'));
        $this->assertSame('pass', $run(['title' => str_repeat('a', 60)], 'title_length'));
        $this->assertSame('warn', $run(['title' => str_repeat('a', 61)], 'title_length'));
        $this->assertSame('fail', $run(['title' => null], 'title_length'));
        $this->assertSame('warn', $run(['meta_description' => str_repeat('a', 69)], 'meta_length'));
        $this->assertSame('pass', $run(['meta_description' => str_repeat('a', 70)], 'meta_length'));
        $this->assertSame('fail', $run(['meta_description' => null], 'meta_length'));
        $this->assertSame('pass', $run(['h1_count' => 1], 'h1'));
        $this->assertSame('fail', $run(['h1_count' => 0], 'h1'));
        $this->assertSame('warn', $run(['h1_count' => 3], 'h1'));
    }

    public function test_duplicates_are_failed_only_for_indexable_pages(): void
    {
        $analyzer = app(PageAnalyzer::class);
        $crawl = $this->completedCrawl();
        $page = $this->addPage($crawl, '/a', ['title' => 'Shared Title Here For The Check Test', 'content_hash' => sha1('x')]);
        $noindex = $this->addPage($crawl, '/b', ['title' => 'Shared Title Here For The Check Test', 'content_hash' => sha1('x'), 'is_indexable' => false]);
        $site = $this->site($crawl, ['titles' => ['shared title here for the check test' => true], 'content' => [sha1('x') => true]]);

        $this->assertSame('fail', $this->check($analyzer->checklist($page, $site, self::NO_IMAGES), 'title_unique')['status']);
        $this->assertSame('fail', $this->check($analyzer->checklist($page, $site, self::NO_IMAGES), 'duplicate_content')['status']);
        $this->assertSame('pass', $this->check($analyzer->checklist($noindex, $site, self::NO_IMAGES), 'title_unique')['status']);
    }

    public function test_keyword_checks_are_not_applicable_without_a_keyword_and_work_with_one(): void
    {
        $analyzer = app(PageAnalyzer::class);
        $crawl = $this->completedCrawl();
        $site = $this->site($crawl);
        $without = $this->addPage($crawl, '/plain');
        $with = $this->addPage($crawl, '/web-design-services', ['target_keyword' => 'web design', 'title' => 'Web design services for growing companies', 'h1' => ['Our design for the web'],
            'intro_text' => 'We build every web design project with care.']);
        $missing = $this->addPage($crawl, '/other', ['target_keyword' => 'garden gnomes']);

        foreach (['keyword_title', 'keyword_h1', 'keyword_intro', 'keyword_url'] as $key) {
            $this->assertSame('na', $this->check($analyzer->checklist($without, $site, self::NO_IMAGES), $key)['status']);
            $this->assertSame('pass', $this->check($analyzer->checklist($with, $site, self::NO_IMAGES), $key)['status'], $key);
            $this->assertSame('fail', $this->check($analyzer->checklist($missing, $site, self::NO_IMAGES), $key)['status'], $key);
        }
    }

    public function test_content_depth_compares_with_thin_limit_and_site_median(): void
    {
        $analyzer = app(PageAnalyzer::class);
        $crawl = $this->completedCrawl();
        $site = $this->site($crawl, ['median' => 1000]);
        $status = fn (int $words) => $this->check($analyzer->checklist($this->addPage($crawl, '/w'.$words, ['word_count' => $words]), $site, self::NO_IMAGES), 'content_depth')['status'];

        $this->assertSame('fail', $status(299));
        $this->assertSame('warn', $status(400));     // above the thin limit but below half the median (500)
        $this->assertSame('pass', $status(500));
        $this->assertSame('pass', $status(5000));
    }

    public function test_image_alt_coverage_counts_decorative_images_as_fine(): void
    {
        $analyzer = app(PageAnalyzer::class);
        $crawl = $this->completedCrawl();
        $site = $this->site($crawl);
        $page = $this->addPage($crawl, '/i');
        $status = fn (array $stats) => $this->check($analyzer->checklist($page, $site, $stats), 'image_alt')['status'];

        $this->assertSame('na', $status(self::NO_IMAGES));
        $this->assertSame('pass', $status(['images' => 4, 'missing_alt' => 0, 'no_dimensions' => 0]));
        $this->assertSame('warn', $status(['images' => 4, 'missing_alt' => 2, 'no_dimensions' => 0]));
        $this->assertSame('fail', $status(['images' => 4, 'missing_alt' => 3, 'no_dimensions' => 0]));
    }

    public function test_search_intent_check_uses_the_keyword_then_the_title(): void
    {
        $analyzer = app(PageAnalyzer::class);
        $crawl = $this->completedCrawl();
        $site = $this->site($crawl);
        $howTo = $this->addPage($crawl, '/g', ['title' => 'How to choose a web host']);
        $unclear = $this->addPage($crawl, '/u', ['title' => 'Acme']);
        $keyword = $this->addPage($crawl, '/k', ['title' => 'Acme', 'target_keyword' => 'buy hosting']);

        $this->assertSame('Informational', $this->check($analyzer->checklist($howTo, $site, self::NO_IMAGES), 'search_intent')['value']);
        $this->assertSame('na', $this->check($analyzer->checklist($unclear, $site, self::NO_IMAGES), 'search_intent')['status']);
        $this->assertSame('Transactional', $this->check($analyzer->checklist($keyword, $site, self::NO_IMAGES), 'search_intent')['value']);
    }

    public function test_median_helper(): void
    {
        $this->assertSame(0, SiteContext::median([]));
        $this->assertSame(5, SiteContext::median([5]));
        $this->assertSame(3, SiteContext::median([5, 1, 3]));
        $this->assertSame(3, SiteContext::median([1, 2, 4, 5]));   // (2 + 4) / 2
    }

    public function test_every_rule_of_the_registry_has_a_complete_fallback_recommendation(): void
    {
        foreach (app(RuleRegistry::class)->all() as $code => $rule) {
            $fallback = $rule->fallback();
            $this->assertNotSame('', $fallback['problem'], $code);
            $this->assertNotSame('', $fallback['why'], $code);
            $this->assertNotEmpty($fallback['steps'], $code);
            $this->assertNotSame('', $fallback['template'], $code);
            $this->assertArrayHasKey($code, Recommendations::TEMPLATES, "$code needs a suggested-fix template");
            $this->assertNotSame('', $rule->explanation(), $code);
        }
    }

    public function test_the_meta_description_template_is_the_one_from_the_guide(): void
    {
        $this->assertStringContainsString('120-155 character description that summarizes <page topic>', app(RuleRegistry::class)->get('META_MISSING')->fallback()['template']);
    }
}
