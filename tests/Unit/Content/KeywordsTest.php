<?php

namespace Tests\Unit\Content;

use App\Services\Content\Keywords;
use Tests\TestCase;

class KeywordsTest extends TestCase
{
    public function test_clean_collapses_whitespace_and_limits_length(): void
    {
        $this->assertSame('web design', Keywords::clean("  web \n  design "));
        $this->assertNull(Keywords::clean('   '));
        $this->assertNull(Keywords::clean(null));
        $this->assertSame(120, mb_strlen(Keywords::clean(str_repeat('ا', 200))));
    }

    public function test_appears_in_needs_every_word_in_any_order_ignoring_case(): void
    {
        $this->assertTrue(Keywords::appearsIn('web design', 'Affordable WEB Design for small firms'));
        $this->assertTrue(Keywords::appearsIn('web design', 'Design of the web'));
        $this->assertFalse(Keywords::appearsIn('web design', 'Website design'));
        $this->assertFalse(Keywords::appearsIn('web design', null));
        $this->assertFalse(Keywords::appearsIn('', 'anything'));
    }

    public function test_appears_in_url_treats_separators_as_spaces(): void
    {
        $this->assertTrue(Keywords::appearsInUrl('web design', 'https://x.com/services/web-design.html'));
        $this->assertTrue(Keywords::appearsInUrl('web design', 'https://x.com/web_design/'));
        $this->assertFalse(Keywords::appearsInUrl('web design', 'https://web-design.example.com/about'));
    }

    public function test_the_page_keyword_wins_over_project_keywords(): void
    {
        $project = ['seo audit', 'web design'];

        $this->assertSame('custom term', Keywords::forPage(' custom term ', 'https://x.com/web-design', $project));
        $this->assertSame('web design', Keywords::forPage(null, 'https://x.com/services/web-design', $project));
        $this->assertNull(Keywords::forPage(null, 'https://x.com/about', $project));
    }

    public function test_project_keywords_are_cleaned_and_deduplicated(): void
    {
        $this->assertSame(['a b', 'c'], Keywords::projectKeywords(['target_keywords' => ['a  b', 'c', 'a b', '', 5]]));
        $this->assertSame([], Keywords::projectKeywords(null));
    }
}
