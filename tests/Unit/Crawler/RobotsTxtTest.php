<?php

namespace Tests\Unit\Crawler;

use App\Services\Crawler\RobotsTxt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M2.5: groups, longest-match precedence, wildcards, crawl-delay, sitemap lines, malformed input. */
class RobotsTxtTest extends TestCase
{
    private function robots(string $content, string $agent = 'SEOExpertBot/1.0 (+https://example.test/bot)'): RobotsTxt
    {
        return RobotsTxt::parse($content, $agent);
    }

    public function test_empty_file_allows_everything(): void
    {
        $this->assertTrue($this->robots('')->isAllowed('/anything'));
        $this->assertTrue($this->robots("# only a comment\n")->isAllowed('/anything'));
        $this->assertTrue(RobotsTxt::allowAll()->isAllowed('/x'));
    }

    public function test_empty_disallow_allows_everything(): void
    {
        $this->assertTrue($this->robots("User-agent: *\nDisallow:\n")->isAllowed('/private'));
    }

    public function test_disallow_all(): void
    {
        $robots = $this->robots("User-agent: *\nDisallow: /\n");

        $this->assertFalse($robots->isAllowed('/'));
        $this->assertFalse($robots->isAllowed('/a/b'));
    }

    public function test_prefix_match(): void
    {
        $robots = $this->robots("User-agent: *\nDisallow: /private\n");

        $this->assertFalse($robots->isAllowed('/private'));
        $this->assertFalse($robots->isAllowed('/private/page'));
        $this->assertFalse($robots->isAllowed('/private-area'));
        $this->assertTrue($robots->isAllowed('/public'));
    }

    public function test_longest_match_wins(): void
    {
        $robots = $this->robots("User-agent: *\nDisallow: /shop\nAllow: /shop/sale\n");

        $this->assertFalse($robots->isAllowed('/shop/cart'));
        $this->assertTrue($robots->isAllowed('/shop/sale/shoes'));
    }

    public function test_allow_wins_a_tie_in_length(): void
    {
        $robots = $this->robots("User-agent: *\nDisallow: /page\nAllow: /page\n");

        $this->assertTrue($robots->isAllowed('/page'));
    }

    public function test_the_order_of_rules_does_not_matter(): void
    {
        $a = $this->robots("User-agent: *\nAllow: /a/b\nDisallow: /a\n");
        $b = $this->robots("User-agent: *\nDisallow: /a\nAllow: /a/b\n");

        $this->assertSame($a->isAllowed('/a/b/c'), $b->isAllowed('/a/b/c'));
        $this->assertTrue($a->isAllowed('/a/b/c'));
        $this->assertFalse($a->isAllowed('/a/x'));
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function wildcardCases(): array
    {
        return [
            'star in the middle' => ["Disallow: /*/private\n", '/a/private', false],
            'star in the middle, other path' => ["Disallow: /*/private\n", '/a/public', true],
            'dollar anchors the end' => ["Disallow: /*.pdf\$\n", '/files/doc.pdf', false],
            'dollar does not match longer' => ["Disallow: /*.pdf\$\n", '/files/doc.pdf?x=1', true],
            'dollar does not match other ending' => ["Disallow: /*.pdf\$\n", '/files/doc.pdfx', true],
            'query string wildcard' => ["Disallow: /*?\n", '/page?id=1', false],
            'query string wildcard, clean url' => ["Disallow: /*?\n", '/page', true],
            'trailing star is the same as a prefix' => ["Disallow: /tmp*\n", '/tmpfile', false],
            'dollar on exact path' => ["Disallow: /exact\$\n", '/exact', false],
            'dollar on exact path longer' => ["Disallow: /exact\$\n", '/exact/more', true],
            'regex characters are literal' => ["Disallow: /a.b\n", '/axb', true],
            'plus is literal' => ["Disallow: /c++\n", '/c++/guide', false],
        ];
    }

    #[DataProvider('wildcardCases')]
    public function test_wildcards(string $rules, string $path, bool $allowed): void
    {
        $this->assertSame($allowed, $this->robots("User-agent: *\n".$rules)->isAllowed($path));
    }

    public function test_a_specific_group_wins_over_the_star_group(): void
    {
        $robots = $this->robots("User-agent: *\nDisallow: /\n\nUser-agent: SEOExpertBot\nDisallow: /secret\n");

        $this->assertTrue($robots->isAllowed('/public'), 'the specific group replaces the * group');
        $this->assertFalse($robots->isAllowed('/secret'));
    }

    public function test_other_bots_group_is_ignored(): void
    {
        $robots = $this->robots("User-agent: Googlebot\nDisallow: /\n\nUser-agent: *\nDisallow: /admin\n");

        $this->assertTrue($robots->isAllowed('/page'));
        $this->assertFalse($robots->isAllowed('/admin'));
    }

    public function test_several_user_agent_lines_share_one_group(): void
    {
        $robots = $this->robots("User-agent: Googlebot\nUser-agent: SEOExpertBot\nDisallow: /shared\n");

        $this->assertFalse($robots->isAllowed('/shared'));
    }

    public function test_agent_matching_is_case_insensitive_and_uses_the_product_token(): void
    {
        $robots = $this->robots("user-agent: seoexpertbot\ndisallow: /x\n", 'SEOExpertBot/2.0 (+https://example.test)');

        $this->assertFalse($robots->isAllowed('/x'));
    }

    public function test_the_longest_matching_agent_name_wins(): void
    {
        $robots = $this->robots("User-agent: bot\nDisallow: /a\n\nUser-agent: SEOExpertBot\nDisallow: /b\n");

        $this->assertTrue($robots->isAllowed('/a'));
        $this->assertFalse($robots->isAllowed('/b'));
    }

    public function test_directives_are_case_insensitive_and_comments_are_stripped(): void
    {
        $robots = $this->robots("USER-AGENT: *   # everyone\nDISALLOW: /hidden # keep out\n");

        $this->assertFalse($robots->isAllowed('/hidden'));
    }

    public function test_crlf_cr_and_a_bom_are_handled(): void
    {
        $this->assertFalse($this->robots("\xEF\xBB\xBFUser-agent: *\r\nDisallow: /a\r\n")->isAllowed('/a'));
        $this->assertFalse($this->robots("User-agent: *\rDisallow: /a\r")->isAllowed('/a'));
    }

    public function test_malformed_lines_are_ignored(): void
    {
        $robots = $this->robots("garbage line\nDisallow /nocolon\n: novalue\nUser-agent: *\nDisallow: /ok\nrandom: thing\n");

        $this->assertFalse($robots->isAllowed('/ok'));
        $this->assertTrue($robots->isAllowed('/nocolon'));
    }

    public function test_rules_before_any_user_agent_are_ignored(): void
    {
        $this->assertTrue($this->robots("Disallow: /x\n")->isAllowed('/x'));
    }

    public function test_crawl_delay_is_read(): void
    {
        $this->assertSame(5.0, $this->robots("User-agent: *\nCrawl-delay: 5\n")->crawlDelay());
        $this->assertSame(1.5, $this->robots("User-agent: *\nCrawl-delay: 1.5\n")->crawlDelay());
        $this->assertNull($this->robots("User-agent: *\nCrawl-delay: abc\n")->crawlDelay());
        $this->assertNull($this->robots("User-agent: *\nDisallow: /\n")->crawlDelay());
    }

    public function test_crawl_delay_belongs_to_the_selected_group(): void
    {
        $robots = $this->robots("User-agent: *\nCrawl-delay: 10\n\nUser-agent: SEOExpertBot\nCrawl-delay: 2\n");

        $this->assertSame(2.0, $robots->crawlDelay());
    }

    public function test_sitemap_lines_apply_to_all_groups_and_are_unique(): void
    {
        $robots = $this->robots("Sitemap: https://example.com/a.xml\nUser-agent: Other\nDisallow: /\nSitemap: https://example.com/b.xml\nSitemap: https://example.com/a.xml\n");

        $this->assertSame(['https://example.com/a.xml', 'https://example.com/b.xml'], $robots->sitemaps());
    }

    public function test_url_check_uses_path_and_query(): void
    {
        $robots = $this->robots("User-agent: *\nDisallow: /search?\n");

        $this->assertFalse($robots->isUrlAllowed('https://example.com/search?q=x'));
        $this->assertTrue($robots->isUrlAllowed('https://example.com/search'));
        $this->assertTrue($robots->isUrlAllowed('https://example.com/'));
    }

    public function test_path_without_leading_slash_is_accepted(): void
    {
        $this->assertFalse($this->robots("User-agent: *\nDisallow: /a\n")->isAllowed('a'));
    }

    public function test_allow_all_can_carry_a_warning(): void
    {
        $this->assertSame(['robots.txt unreachable'], RobotsTxt::allowAll('robots.txt unreachable')->warnings);
    }
}
