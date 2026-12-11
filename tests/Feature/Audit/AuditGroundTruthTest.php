<?php

namespace Tests\Feature\Audit;

use App\Enums\IssueStatus;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Page;
use App\Services\Audit\AuditRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CrawlsFixtureSite;
use Tests\Support\FixtureSite;
use Tests\TestCase;

/**
 * TC-09 / TC-10: crawl + audit of the seeded-problem fixture site must produce every technical and performance problem
 * listed in tests/Fixtures/expected-issues.json, and no high or critical issue that is not on that list.
 */
class AuditGroundTruthTest extends TestCase
{
    use CrawlsFixtureSite, RefreshDatabase;

    /** planted issue => rule code (technical + performance, Module 3) */
    private const TECHNICAL = [
        'broken_internal_link_404' => 'BROKEN_INTERNAL_LINK',
        'server_error_5xx' => 'HTTP_5XX',
        'redirect_chain' => 'REDIRECT_CHAIN',
        'redirect_loop' => 'REDIRECT_LOOP',
        'noindex' => 'NOINDEX_UNEXPECTED',
        'canonical_points_elsewhere' => 'CANONICAL_TO_OTHER_URL',
        'canonical_to_404' => 'CANONICAL_TARGET_BROKEN',
        'orphan_page' => 'ORPHAN_PAGE',
        'deep_page' => 'DEEP_PAGE',
        'mixed_content' => 'MIXED_CONTENT',
        'blocked_by_robots_but_in_sitemap' => 'BLOCKED_BY_ROBOTS_UNEXPECTED',
        'tracking_parameters_in_links' => 'DUPLICATE_URL_PARAMS',
        'sitemap_url_returns_404' => 'SITEMAP_URL_ERROR',
    ];

    /** planted problems that Module 4 (on-page and content analysis) detects: planted issue => rule code */
    private const MODULE_4 = [
        'title_missing' => 'TITLE_MISSING', 'title_duplicate' => 'TITLE_DUPLICATE', 'title_too_short' => 'TITLE_TOO_SHORT', 'title_too_long' => 'TITLE_TOO_LONG',
        'meta_description_missing' => 'META_MISSING', 'meta_description_duplicate' => 'META_DUPLICATE', 'meta_description_too_long' => 'META_TOO_LONG',
        'h1_missing' => 'H1_MISSING', 'h1_multiple' => 'H1_MULTIPLE', 'heading_level_skipped' => 'HEADING_SKIP', 'images_without_alt' => 'IMG_ALT_MISSING',
        'thin_content' => 'THIN_CONTENT', 'duplicate_content' => 'DUPLICATE_CONTENT', 'viewport_missing' => 'VIEWPORT_MISSING',
    ];

    private function auditedFixture(): array
    {
        $project = $this->fixtureProject();
        $crawl = $this->crawl($project);
        app(AuditRunner::class)->run($crawl);

        return [$project, $crawl->refresh()];
    }

    private function path(string $url): string
    {
        return parse_url($url, PHP_URL_PATH) ?: '/';
    }

    /** @return list<string> */
    private function plantedPaths(array $planted): array
    {
        return array_values(array_filter(array_merge(
            isset($planted['url']) ? [$planted['url']] : [],
            $planted['urls'] ?? [],
        )));
    }

    public function test_tc09_every_planted_technical_problem_is_reported_and_nothing_unexpected_is_serious(): void
    {
        [, $crawl] = $this->auditedFixture();
        $issues = Issue::where('crawl_id', $crawl->id)->get();
        $byRule = $issues->groupBy('rule_code')->map(fn ($g) => $g->map(fn ($i) => $this->path($i->evidence['url'] ?? ''))->all());

        $planted = FixtureSite::truth()['planted'];
        $accounted = array_merge(array_keys(self::TECHNICAL), array_keys(self::MODULE_4));
        foreach ($planted as $entry) {
            $this->assertContains($entry['issue'], $accounted, "planted issue {$entry['issue']} is not assigned to Module 3 or Module 4");
        }

        $allowedSerious = [];
        foreach ($planted as $entry) {
            $rule = self::TECHNICAL[$entry['issue']] ?? self::MODULE_4[$entry['issue']] ?? null;
            if ($rule === null) {
                continue;
            }
            foreach ($this->plantedPaths($entry) as $path) {
                $this->assertContains($path, $byRule[$rule] ?? [], "{$entry['issue']}: $rule was not reported for $path");
                $allowedSerious[] = $path;
            }
            $allowedSerious[] = $entry['linked_from'] ?? $path;
        }
        // The 404 page itself is reported too (HTTP_4XX), as is the 404 that /missing-page.html links to.
        $this->assertContains('/gone.html', $byRule['HTTP_4XX']);
        $this->assertContains('/missing-page.html', $byRule['HTTP_4XX']);

        $serious = $issues->filter(fn ($i) => in_array($i->severity->value, ['critical', 'high'], true));
        foreach ($serious as $issue) {
            $this->assertContains($this->path($issue->evidence['url']), $allowedSerious, "unexpected {$issue->severity->value} issue {$issue->rule_code} on {$issue->evidence['url']}");
        }
        $this->assertGreaterThan(0, $serious->count());
    }

    public function test_tc09_every_planted_on_page_and_content_problem_is_reported_and_clean_pages_stay_clean(): void
    {
        [, $crawl] = $this->auditedFixture();
        $byRule = Issue::where('crawl_id', $crawl->id)->get()->groupBy('rule_code')->map(fn ($g) => $g->map(fn ($i) => $this->path($i->evidence['url'] ?? ''))->all());

        foreach (FixtureSite::truth()['planted'] as $entry) {
            $rule = self::MODULE_4[$entry['issue']] ?? null;
            if ($rule === null) {
                continue;
            }
            foreach ($this->plantedPaths($entry) as $path) {
                $this->assertContains($path, $byRule[$rule] ?? [], "{$entry['issue']}: $rule was not reported for $path");
            }
        }

        // images_without_alt: the image without an alt attribute is reported, the decorative alt="" image is not
        $alt = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'IMG_ALT_MISSING')->get();
        $this->assertCount(1, $alt);
        $this->assertSame(1, $alt->first()->evidence['count']);

        // The home page is the clean reference page: no title, description, heading, content or mobile problem is reported for it.
        $homeRules = Issue::where('crawl_id', $crawl->id)->whereHas('page', fn ($q) => $q->where('depth', 0))->pluck('rule_code')->all();
        foreach (['TITLE_MISSING', 'TITLE_DUPLICATE', 'TITLE_TOO_SHORT', 'TITLE_TOO_LONG', 'META_MISSING', 'META_DUPLICATE', 'META_TOO_LONG', 'H1_MISSING', 'H1_MULTIPLE', 'THIN_CONTENT', 'DUPLICATE_CONTENT', 'VIEWPORT_MISSING'] as $code) {
            $this->assertNotContains($code, $homeRules, "the home page must not have $code");
        }
        $this->assertNull($crawl->score->fresh()->authority);
        $this->assertNotNull($crawl->score->on_page);
        $this->assertNotNull($crawl->score->content);
        $this->assertGreaterThan(0, Page::where('crawl_id', $crawl->id)->whereNotNull('seo_score')->count());
    }

    public function test_tc10_fixing_a_duplicate_title_and_crawling_again_resolves_it_and_raises_the_page_score(): void
    {
        [$project, $first] = $this->auditedFixture();
        $contact = $project->base_url.'/contact.html';
        $before = (int) Page::where('crawl_id', $first->id)->where('url', $contact)->value('seo_score');
        $this->assertGreaterThan(0, Issue::where('crawl_id', $first->id)->where('rule_code', 'TITLE_DUPLICATE')->where('evidence->url', $contact)->count());

        // The planted problems of /contact.html: shared title and no description. Fix both.
        $html = file_get_contents(__DIR__.'/../../Fixtures/site/contact.html');
        $html = str_replace('<title>Acme Web Studio - Contact and Services Information</title>', '<title>Contact Acme Web Studio - phone, email and office address</title><meta name="description" content="Get in touch with Acme Web Studio by phone or email, or visit our office; we answer every message within one working day.">', $html);
        $this->fake()->addPage($contact, $html);

        $second = $this->crawl($project);
        app(AuditRunner::class)->run($second);

        $this->assertSame(0, Issue::where('crawl_id', $second->id)->where('rule_code', 'TITLE_DUPLICATE')->where('evidence->url', $contact)->count());
        $this->assertSame(IssueStatus::Fixed, $first->issues()->where('rule_code', 'TITLE_DUPLICATE')->where('evidence->url', $contact)->first()->status);
        $this->assertGreaterThan($before, (int) Page::where('crawl_id', $second->id)->where('url', $contact)->value('seo_score'));
        $this->assertGreaterThanOrEqual($first->score->on_page, $second->refresh()->score->on_page);
    }

    public function test_the_fixture_is_scored_and_the_clean_parts_stay_clean(): void
    {
        [, $crawl] = $this->auditedFixture();
        $score = $crawl->score;

        $this->assertNotNull($score->overall);
        $this->assertLessThan(100, $score->technical);
        $this->assertSame(100, $score->performance, 'no slow, large or heavy page is planted in the fixture');
        $this->assertNotNull($score->on_page, 'Module 4 adds the on-page score');
        $this->assertNotNull($score->content, 'Module 4 adds the content score');
        $this->assertNull($score->authority);
        $this->assertSame(0, Issue::where('crawl_id', $crawl->id)->whereIn('rule_code', ['SLOW_RESPONSE', 'LARGE_HTML', 'TOO_MANY_RESOURCES'])->count());
        $this->assertNull($crawl->rule_errors);
    }

    public function test_tc10_fixing_a_planted_problem_and_crawling_again_does_not_lower_the_score(): void
    {
        [$project, $first] = $this->auditedFixture();
        $before = $first->score->overall;

        // the dead page the home page links to now exists
        $this->fake()->addPage($project->base_url.'/missing-page.html', '<html lang="en"><head><title>Found it</title><link rel="canonical" href="'.$project->base_url.'/missing-page.html"></head><body><h1>Found</h1><p>'.str_repeat('words ', 120).'</p></body></html>');
        $second = $this->crawl($project);
        app(AuditRunner::class)->run($second);
        $second->refresh();

        $this->assertGreaterThanOrEqual($before, $second->score->overall);
        $this->assertSame(0, Issue::where('crawl_id', $second->id)->where('rule_code', 'HTTP_4XX')->where('evidence->url', $project->base_url.'/missing-page.html')->count());
        $this->assertSame(IssueStatus::Fixed, $first->issues()->where('rule_code', 'HTTP_4XX')->where('evidence->url', $project->base_url.'/missing-page.html')->first()->status);
        $this->assertGreaterThanOrEqual(2, $second->score->counts['fixed'], 'the 404 page and the broken link are both fixed');
    }

    public function test_crawl_facts_for_the_site_rules_are_recorded_by_the_crawler(): void
    {
        [, $crawl] = $this->auditedFixture();

        $this->assertSame('found', $crawl->siteFact('robots'));
        $this->assertTrue($crawl->siteFact('sitemap_checked'));
        $this->assertSame(FixtureSite::truth()['structure']['sitemap_urls'], $crawl->siteFact('sitemap_urls'));
    }

    public function test_a_site_without_robots_and_sitemap_gets_both_site_issues(): void
    {
        $project = $this->fixtureProject('bare-site.com');
        $this->fake()->remove($project->base_url.'/robots.txt')->remove($project->base_url.'/sitemap.xml');
        $crawl = $this->crawl($project);
        app(AuditRunner::class)->run($crawl);

        $codes = Issue::where('crawl_id', $crawl->id)->pluck('rule_code')->unique();
        $this->assertTrue($codes->contains('ROBOTS_TXT_MISSING'));
        $this->assertTrue($codes->contains('SITEMAP_MISSING'));
        $this->assertSame('missing', $crawl->fresh()->siteFact('robots'));
    }
}
