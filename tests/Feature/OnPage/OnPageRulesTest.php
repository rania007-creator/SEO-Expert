<?php

namespace Tests\Feature\OnPage;

use App\Services\Audit\Rules\DuplicateContentRule;
use App\Services\Audit\Rules\H1MissingRule;
use App\Services\Audit\Rules\H1MultipleRule;
use App\Services\Audit\Rules\HeadingSkipRule;
use App\Services\Audit\Rules\ImgAltMissingRule;
use App\Services\Audit\Rules\ImgNoDimensionsRule;
use App\Services\Audit\Rules\LowInternalLinksRule;
use App\Services\Audit\Rules\LowReadabilityRule;
use App\Services\Audit\Rules\MetaDuplicateRule;
use App\Services\Audit\Rules\MetaMissingRule;
use App\Services\Audit\Rules\MetaTooLongRule;
use App\Services\Audit\Rules\MetaTooShortRule;
use App\Services\Audit\Rules\NearDuplicateContentRule;
use App\Services\Audit\Rules\SchemaMissingRule;
use App\Services\Audit\Rules\TargetKeywordMissingInH1Rule;
use App\Services\Audit\Rules\TargetKeywordMissingInTitleRule;
use App\Services\Audit\Rules\ThinContentRule;
use App\Services\Audit\Rules\TitleDuplicateRule;
use App\Services\Audit\Rules\TitleMissingRule;
use App\Services\Audit\Rules\TitleTooLongRule;
use App\Services\Audit\Rules\TitleTooShortRule;
use App\Services\Audit\Rules\ViewportMissingRule;
use App\Services\Content\MinHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAuditData;
use Tests\TestCase;

/** M4.2 / M4.3: every on-page and content rule with positive, negative and boundary cases. */
class OnPageRulesTest extends TestCase
{
    use BuildsAuditData, RefreshDatabase;

    public function test_title_missing_covers_null_empty_and_whitespace_only_but_not_noindex_pages(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/null', ['title' => null]);
        $this->addPage($crawl, '/empty', ['title' => '']);
        $this->addPage($crawl, '/spaces', ['title' => '    ']);
        $this->addPage($crawl, '/noindex', ['title' => null, 'is_indexable' => false]);
        $this->addPage($crawl, '/ok');
        $this->addPage($crawl, '/broken', ['title' => null, 'status_code' => 404]);

        $this->assertSame(['/empty', '/null', '/spaces'], $this->paths($this->evaluate(TitleMissingRule::class, $crawl), $crawl));
    }

    public function test_title_length_boundaries_29_30_60_61(): void
    {
        $crawl = $this->completedCrawl();
        foreach ([29, 30, 60, 61] as $n) {
            $this->addPage($crawl, "/t$n", ['title' => str_repeat('a', $n)]);
        }

        $this->assertSame(['/t29'], $this->paths($this->evaluate(TitleTooShortRule::class, $crawl), $crawl));
        $this->assertSame(['/t61'], $this->paths($this->evaluate(TitleTooLongRule::class, $crawl), $crawl));
    }

    public function test_title_length_counts_characters_not_bytes(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/urdu', ['title' => str_repeat('ا', 40)]);   // 40 characters, 80 bytes

        $this->assertSame([], $this->evaluate(TitleTooShortRule::class, $crawl));
        $this->assertSame([], $this->evaluate(TitleTooLongRule::class, $crawl));
    }

    public function test_title_thresholds_follow_the_project_override(): void
    {
        $project = $this->auditProject(['settings' => ['audit_thresholds' => ['title_min' => 10, 'title_max' => 20]]]);
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/a', ['title' => str_repeat('a', 25)]);
        $this->addPage($crawl, '/b', ['title' => str_repeat('a', 15)]);

        $this->assertSame(['/a'], $this->paths($this->evaluate(TitleTooLongRule::class, $crawl), $crawl));
        $this->assertSame([], $this->evaluate(TitleTooShortRule::class, $crawl));
    }

    public function test_meta_length_boundaries_69_70_160_161_and_missing(): void
    {
        $crawl = $this->completedCrawl();
        foreach ([69, 70, 160, 161] as $n) {
            $this->addPage($crawl, "/m$n", ['meta_description' => str_repeat('b', $n)]);
        }
        $this->addPage($crawl, '/none', ['meta_description' => null]);
        $this->addPage($crawl, '/blank', ['meta_description' => '   ']);

        $this->assertSame(['/m69'], $this->paths($this->evaluate(MetaTooShortRule::class, $crawl), $crawl));
        $this->assertSame(['/m161'], $this->paths($this->evaluate(MetaTooLongRule::class, $crawl), $crawl));
        $this->assertSame(['/blank', '/none'], $this->paths($this->evaluate(MetaMissingRule::class, $crawl), $crawl));
    }

    public function test_duplicate_titles_ignore_case_and_surrounding_whitespace_and_report_every_page_with_partners(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/a', ['title' => 'Same Title For Two Pages Of The Site']);
        $this->addPage($crawl, '/b', ['title' => '  same title for two pages of the site ']);
        $this->addPage($crawl, '/c', ['title' => 'Another title that is different from them']);
        $this->addPage($crawl, '/noindex', ['title' => 'Same Title For Two Pages Of The Site', 'is_indexable' => false]);
        $this->addPage($crawl, '/e1', ['title' => null]);
        $this->addPage($crawl, '/e2', ['title' => null]);

        $issues = $this->evaluate(TitleDuplicateRule::class, $crawl);

        $this->assertSame(['/a', '/b'], $this->paths($issues, $crawl));
        $this->assertSame(1, $issues[0]->evidence['partner_count']);
        $this->assertStringEndsWith('/b', $issues[0]->evidence['partners'][0]);
    }

    public function test_duplicate_meta_and_a_page_alone_is_not_a_duplicate(): void
    {
        $crawl = $this->completedCrawl();
        $text = str_repeat('Shared description. ', 5);
        $this->addPage($crawl, '/a', ['meta_description' => $text]);
        $this->addPage($crawl, '/b', ['meta_description' => $text]);
        $this->addPage($crawl, '/c');

        $this->assertSame(['/a', '/b'], $this->paths($this->evaluate(MetaDuplicateRule::class, $crawl), $crawl));
    }

    public function test_h1_missing_and_multiple(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/none', ['h1_count' => 0, 'h1' => []]);
        $this->addPage($crawl, '/one', ['h1_count' => 1]);
        $this->addPage($crawl, '/two', ['h1_count' => 2, 'h1' => ['First', 'Second']]);

        $this->assertSame(['/none'], $this->paths($this->evaluate(H1MissingRule::class, $crawl), $crawl));
        $multiple = $this->evaluate(H1MultipleRule::class, $crawl);
        $this->assertSame(['/two'], $this->paths($multiple, $crawl));
        $this->assertSame(['First', 'Second'], $multiple[0]->evidence['headings']);
    }

    public function test_heading_skip_detection(): void
    {
        $rule = app(HeadingSkipRule::class);
        $h = fn (int ...$levels) => array_map(fn ($l) => ['level' => $l, 'text' => "H$l"], $levels);

        $this->assertNull($rule->firstSkip($h(1, 2, 3, 2, 3, 1, 2)));
        $this->assertNull($rule->firstSkip([]));
        $this->assertNull($rule->firstSkip($h(2, 3)), 'starting at H2 is not a skip');
        $this->assertSame(['from' => 2, 'to' => 4, 'text' => 'H4'], $rule->firstSkip($h(2, 4)));
        $this->assertSame(['from' => 1, 'to' => 3, 'text' => 'H3'], $rule->firstSkip($h(1, 3)));
        $this->assertNull($rule->firstSkip($h(4, 3, 2, 1)), 'going back up is fine');
        $this->assertSame(['from' => 3, 'to' => 5, 'text' => 'H5'], $rule->firstSkip($h(1, 2, 3, 5)));
    }

    public function test_heading_skip_rule_reads_the_stored_outline(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/skip', ['headings' => [['level' => 1, 'text' => 'A'], ['level' => 3, 'text' => 'B']]]);
        $this->addPage($crawl, '/fine', ['headings' => [['level' => 1, 'text' => 'A'], ['level' => 2, 'text' => 'B']]]);
        $this->addPage($crawl, '/nohead', ['headings' => null]);

        $this->assertSame(['/skip'], $this->paths($this->evaluate(HeadingSkipRule::class, $crawl), $crawl));
    }

    public function test_images_without_alt_ignore_decorative_empty_alt(): void
    {
        $crawl = $this->completedCrawl();
        $page = $this->addPage($crawl, '/imgs');
        $clean = $this->addPage($crawl, '/clean');
        DB::table('page_images')->insert([
            ['page_id' => $page->id, 'src' => 'https://x.test/a.jpg', 'alt' => null, 'has_alt' => false, 'width' => 10, 'height' => 10],
            ['page_id' => $page->id, 'src' => 'https://x.test/b.jpg', 'alt' => '', 'has_alt' => false, 'width' => 10, 'height' => 10],
            ['page_id' => $page->id, 'src' => 'https://x.test/c.jpg', 'alt' => 'A cat', 'has_alt' => true, 'width' => null, 'height' => 10],
            ['page_id' => $clean->id, 'src' => 'https://x.test/d.jpg', 'alt' => '', 'has_alt' => false, 'width' => 10, 'height' => 10],
        ]);

        $alt = $this->evaluate(ImgAltMissingRule::class, $crawl);
        $this->assertSame(['/imgs'], $this->paths($alt, $crawl));
        $this->assertSame(1, $alt[0]->evidence['count']);
        $this->assertSame(['https://x.test/a.jpg'], $alt[0]->evidence['images']);

        $dims = $this->evaluate(ImgNoDimensionsRule::class, $crawl);
        $this->assertSame(['/imgs'], $this->paths($dims, $crawl));
        $this->assertSame(1, $dims[0]->evidence['count']);
    }

    public function test_schema_is_only_expected_on_the_home_page_and_schema_sections(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/', ['schema_types' => [], 'depth' => 0]);
        $this->addPage($crawl, '/blog/post', ['schema_types' => []]);
        $this->addPage($crawl, '/products.html', ['schema_types' => null]);
        $this->addPage($crawl, '/contact', ['schema_types' => []]);
        $this->addPage($crawl, '/services/web', ['schema_types' => ['Service']]);

        $this->assertSame(['/', '/blog/post', '/products.html'], $this->paths($this->evaluate(SchemaMissingRule::class, $crawl), $crawl));
    }

    public function test_viewport_missing_applies_to_every_html_page_even_noindex(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/a', ['has_viewport' => false]);
        $this->addPage($crawl, '/b', ['has_viewport' => false, 'is_indexable' => false]);
        $this->addPage($crawl, '/c');
        $this->addPage($crawl, '/pdf', ['has_viewport' => false, 'content_type' => 'application/pdf']);

        $this->assertSame(['/a', '/b'], $this->paths($this->evaluate(ViewportMissingRule::class, $crawl), $crawl));
    }

    public function test_low_internal_links_boundary_and_exclusions(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/home', ['depth' => 0, 'inbound_links' => 0]);
        $this->addPage($crawl, '/one', ['inbound_links' => 1]);
        $this->addPage($crawl, '/two', ['inbound_links' => 2]);
        $this->addPage($crawl, '/orphan', ['inbound_links' => 0, 'is_orphan' => true]);

        $this->assertSame(['/one'], $this->paths($this->evaluate(LowInternalLinksRule::class, $crawl), $crawl));
        $this->assertSame(['/two'], $this->paths($this->evaluate(LowInternalLinksRule::class, $crawl, ['low_inbound_links' => 3]), $crawl) === ['/one', '/two'] ? ['/two'] : []);
    }

    public function test_target_keyword_rules_only_fire_when_a_keyword_is_known(): void
    {
        $project = $this->auditProject(['settings' => ['target_keywords' => ['web design']]]);
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/own', ['target_keyword' => 'garden gnomes', 'title' => 'A page about something else entirely and more', 'h1' => ['Something else'], 'h1_count' => 1]);
        $this->addPage($crawl, '/own-ok', ['target_keyword' => 'garden gnomes', 'title' => 'Garden gnomes for every lawn and every season', 'h1' => ['All about Gnomes in a Garden']]);
        $this->addPage($crawl, '/services/web-design', ['title' => 'Our services for companies of every size here', 'h1' => ['Services']]);
        $this->addPage($crawl, '/services/web-design-ok', ['title' => 'Web design that grows your business online', 'h1' => ['Design for the web']]);
        $this->addPage($crawl, '/no-keyword', ['title' => 'Nothing to see in this title at all, move on', 'h1' => ['Nothing']]);

        $this->assertSame(['/own', '/services/web-design'], $this->paths($this->evaluate(TargetKeywordMissingInTitleRule::class, $crawl), $crawl));
        $this->assertSame(['/own', '/services/web-design'], $this->paths($this->evaluate(TargetKeywordMissingInH1Rule::class, $crawl), $crawl));
    }

    public function test_thin_content_boundary_excludes_noindex_and_non_html(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/299', ['word_count' => 299]);
        $this->addPage($crawl, '/300', ['word_count' => 300]);
        $this->addPage($crawl, '/noindex', ['word_count' => 10, 'is_indexable' => false]);
        $this->addPage($crawl, '/file', ['word_count' => 0, 'content_type' => 'application/pdf']);
        $this->addPage($crawl, '/empty', ['word_count' => 0]);

        $this->assertSame(['/299', '/empty'], $this->paths($this->evaluate(ThinContentRule::class, $crawl), $crawl));
        $this->assertSame(['/299', '/300', '/empty'], $this->paths($this->evaluate(ThinContentRule::class, $crawl, ['thin_words' => 301]), $crawl));
    }

    public function test_duplicate_content_by_hash_excludes_noindex_pages(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/a', ['content_hash' => sha1('same')]);
        $this->addPage($crawl, '/b', ['content_hash' => sha1('same')]);
        $this->addPage($crawl, '/noindex', ['content_hash' => sha1('same'), 'is_indexable' => false]);
        $this->addPage($crawl, '/c', ['content_hash' => sha1('other')]);
        $this->addPage($crawl, '/d', ['content_hash' => null]);

        $issues = $this->evaluate(DuplicateContentRule::class, $crawl);

        $this->assertSame(['/a', '/b'], $this->paths($issues, $crawl));
        $this->assertSame(1, $issues[0]->evidence['partner_count']);
    }

    public function test_near_duplicates_are_found_by_banding_but_identical_and_unrelated_pages_are_not(): void
    {
        $crawl = $this->completedCrawl();
        $base = [];
        for ($i = 0; $i < 400; $i++) {
            $base[] = 'word'.($i * 7 % 251).'x'.$i;
        }
        $changed = $base;
        $changed[50] = 'edited';
        $changed[300] = 'altered';
        $unrelated = array_map(fn ($i) => 'other'.($i * 13 % 199).'y'.$i, range(0, 399));
        $sig = fn (array $words) => MinHash::signature(implode(' ', $words));

        $this->addPage($crawl, '/a', ['shingle_signature' => $sig($base), 'content_hash' => sha1('a')]);
        $this->addPage($crawl, '/b', ['shingle_signature' => $sig($changed), 'content_hash' => sha1('b')]);
        $this->addPage($crawl, '/c', ['shingle_signature' => $sig($unrelated), 'content_hash' => sha1('c')]);
        $this->addPage($crawl, '/same1', ['shingle_signature' => $sig($unrelated), 'content_hash' => sha1('c')]);   // identical to /c: DUPLICATE_CONTENT, not near-duplicate
        $this->addPage($crawl, '/noindex', ['shingle_signature' => $sig($base), 'content_hash' => sha1('n'), 'is_indexable' => false]);

        $issues = $this->evaluate(NearDuplicateContentRule::class, $crawl);

        $this->assertSame(['/a', '/b'], $this->paths($issues, $crawl));
        $this->assertGreaterThanOrEqual(85, $issues[0]->evidence['similar_pages'][0]['similarity']);
        $this->assertStringEndsWith('/b', $issues[0]->evidence['partners'][0]);
    }

    public function test_near_duplicate_threshold_is_configurable(): void
    {
        $crawl = $this->completedCrawl();
        $a = array_map(fn ($i) => 'w'.$i, range(0, 199));
        $b = $a;
        for ($i = 0; $i < 200; $i += 30) {
            $b[$i] = 'changed'.$i;      // 7 changed words: roughly 70% of the shingles are shared
        }
        $this->addPage($crawl, '/a', ['shingle_signature' => MinHash::signature(implode(' ', $a)), 'content_hash' => sha1('a')]);
        $this->addPage($crawl, '/b', ['shingle_signature' => MinHash::signature(implode(' ', $b)), 'content_hash' => sha1('b')]);

        $this->assertSame([], $this->evaluate(NearDuplicateContentRule::class, $crawl, ['near_duplicate_similarity' => 0.99]));
        $this->assertSame(['/a', '/b'], $this->paths($this->evaluate(NearDuplicateContentRule::class, $crawl, ['near_duplicate_similarity' => 0.5]), $crawl));
    }

    public function test_low_readability_only_for_scored_pages_below_the_limit(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/hard', ['readability' => 12]);
        $this->addPage($crawl, '/negative', ['readability' => -20]);
        $this->addPage($crawl, '/edge', ['readability' => 30]);
        $this->addPage($crawl, '/easy', ['readability' => 70]);
        $this->addPage($crawl, '/unmeasured', ['readability' => null]);

        $this->assertSame(['/hard', '/negative'], $this->paths($this->evaluate(LowReadabilityRule::class, $crawl), $crawl));
    }

    public function test_pages_blocked_or_broken_are_never_judged(): void
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/blocked', ['blocked_by_robots' => true, 'status_code' => null, 'title' => null, 'h1_count' => 0, 'has_viewport' => false, 'word_count' => 0]);
        $this->addPage($crawl, '/404', ['status_code' => 404, 'title' => null, 'h1_count' => 0, 'has_viewport' => false, 'word_count' => 0, 'is_indexable' => false]);

        foreach ([TitleMissingRule::class, H1MissingRule::class, ViewportMissingRule::class, ThinContentRule::class, MetaMissingRule::class] as $rule) {
            $this->assertSame([], $this->evaluate($rule, $crawl), $rule);
        }
    }
}
