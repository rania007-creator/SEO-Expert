<?php

namespace Tests\Unit\Crawler;

use App\Services\Crawler\PageParser;
use Tests\TestCase;

/** M2.7: every extracted field, broken HTML, encodings, base tag, big pages. */
class PageParserTest extends TestCase
{
    private function parse(string $html, string $url = 'https://example.com/dir/page.html', string $domain = 'example.com')
    {
        return (new PageParser)->parse($html, $url, $domain);
    }

    private function page(string $head, string $body = '<h1>Hi</h1><p>Some words here.</p>'): string
    {
        return "<!DOCTYPE html><html lang=\"en-GB\"><head>$head</head><body>$body</body></html>";
    }

    public function test_title_and_description_are_cleaned(): void
    {
        $p = $this->parse($this->page("<title>\n  Hello   World \n</title><meta name=\"Description\" content=\"  A  short\n description \">"));

        $this->assertSame('Hello World', $p->title);
        $this->assertSame('A short description', $p->metaDescription);
    }

    public function test_missing_title_and_description_are_null(): void
    {
        $p = $this->parse($this->page(''));

        $this->assertNull($p->title);
        $this->assertNull($p->metaDescription);
    }

    public function test_headings_keep_document_order_and_h1_is_listed(): void
    {
        $p = $this->parse($this->page('', '<h2>Intro</h2><h1>Main</h1><h4>Deep</h4><h1>Second</h1>'));

        $this->assertSame(['Main', 'Second'], $p->h1);
        $this->assertSame([2, 1, 4, 1], array_column($p->headings, 'level'));
        $this->assertSame(['Intro', 'Main', 'Deep', 'Second'], array_column($p->headings, 'text'));
    }

    public function test_page_without_h1(): void
    {
        $this->assertSame([], $this->parse($this->page('', '<h2>Only h2</h2>'))->h1);
    }

    public function test_robots_meta_canonical_viewport_lang_and_open_graph(): void
    {
        $p = $this->parse($this->page('<meta name="ROBOTS" content="NoIndex, Follow"><link rel="Canonical" href="/canon/"><meta name="viewport" content="width=device-width"><meta property="og:title" content="x">'));

        $this->assertSame('noindex, follow', $p->robotsMeta);
        $this->assertSame('https://example.com/canon/', $p->canonicalUrl);
        $this->assertTrue($p->hasViewport);
        $this->assertTrue($p->hasOpenGraph);
        $this->assertSame('en-GB', $p->lang);
    }

    public function test_googlebot_meta_is_used_when_there_is_no_robots_meta(): void
    {
        $this->assertSame('noindex', $this->parse($this->page('<meta name="googlebot" content="noindex">'))->robotsMeta);
    }

    public function test_missing_viewport_og_and_lang(): void
    {
        $p = $this->parse('<html><head><title>x</title></head><body>hi</body></html>');

        $this->assertFalse($p->hasViewport);
        $this->assertFalse($p->hasOpenGraph);
        $this->assertNull($p->lang);
        $this->assertNull($p->canonicalUrl);
    }

    public function test_word_count_ignores_script_style_noscript_and_head_text(): void
    {
        $p = $this->parse($this->page('<title>Ignored title words</title><style>.a{color:red}</style>', '<p>One two three</p><script>var four = "five six";</script><noscript>seven eight</noscript><style>p{}</style><p>nine</p>'));

        $this->assertSame(4, $p->wordCount);
    }

    public function test_word_count_handles_unicode_and_apostrophes(): void
    {
        $p = $this->parse($this->page('', "<p>Café déjà vu — don't stop, 2024 wins!</p>"));

        $this->assertSame(7, $p->wordCount);
    }

    public function test_adjacent_blocks_do_not_glue_words_together(): void
    {
        $this->assertSame(2, $this->parse($this->page('', '<p>alpha</p><p>beta</p>'))->wordCount);
    }

    public function test_content_hash_ignores_case_and_whitespace_and_differs_for_other_text(): void
    {
        $a = $this->parse($this->page('', '<p>Hello   World</p>'));
        $b = $this->parse($this->page('<title>other</title>', "<p>hello\n world</p>"));
        $c = $this->parse($this->page('', '<p>Something else</p>'));

        $this->assertSame($a->contentHash, $b->contentHash);
        $this->assertNotSame($a->contentHash, $c->contentHash);
    }

    public function test_text_excerpt_is_capped_at_500_characters(): void
    {
        $p = $this->parse($this->page('', '<p>'.str_repeat('word ', 400).'</p>'));

        $this->assertSame(500, mb_strlen($p->textExcerpt));
    }

    public function test_links_are_resolved_classified_and_tracking_is_stripped(): void
    {
        $p = $this->parse($this->page('', '
            <a href="sibling.html">Sibling</a>
            <a href="../up.html" rel="nofollow noopener">Up</a>
            <a href="/abs?utm_source=x&b=1&a=2#frag">Abs</a>
            <a href="https://www.example.com/www">Www</a>
            <a href="https://other.com/page">External</a>
            <a href="mailto:me@example.com">Mail</a>
            <a href="javascript:void(0)">JS</a>
            <a href="#top">Jump</a>
            <a href="">Empty</a>
            <a>No href</a>'));

        $this->assertSame([
            'https://example.com/dir/sibling.html', 'https://example.com/up.html', 'https://example.com/abs?a=2&b=1',
            'https://www.example.com/www', 'https://other.com/page',
        ], array_column($p->links, 'to_url'));
        $this->assertSame([true, true, true, true, false], array_column($p->links, 'is_internal'));
        $this->assertSame([false, true, false, false, false], array_column($p->links, 'is_nofollow'));
        $this->assertSame('nofollow noopener', $p->links[1]['rel']);
        $this->assertSame('Sibling', $p->links[0]['anchor_text']);
    }

    public function test_anchor_text_falls_back_to_image_alt(): void
    {
        $p = $this->parse($this->page('', '<a href="/x"><img src="/i.png" alt="Logo link"></a><a href="/y"><img src="/j.png"></a>'));

        $this->assertSame('Logo link', $p->links[0]['anchor_text']);
        $this->assertNull($p->links[1]['anchor_text']);
    }

    public function test_base_href_changes_how_relative_links_resolve(): void
    {
        $p = $this->parse($this->page('<base href="https://example.com/other/">', '<a href="rel.html">Rel</a><img src="pic.png" alt="x">'));

        $this->assertSame('https://example.com/other/rel.html', $p->links[0]['to_url']);
        $this->assertSame('https://example.com/other/pic.png', $p->images[0]['src']);
    }

    public function test_images_alt_states_and_dimensions(): void
    {
        $p = $this->parse($this->page('', '<img src="a.png" alt="A photo" width="100" height="50px"><img src="b.png" alt=""><img src="c.png"><img src="data:image/png;base64,AAAA" alt="inline">'));

        $this->assertCount(3, $p->images, 'data URIs are not crawlable images');
        $this->assertSame([true, false, false], array_column($p->images, 'has_alt'));
        $this->assertSame(['A photo', '', null], array_column($p->images, 'alt'));
        $this->assertSame(100, $p->images[0]['width']);
        $this->assertSame(50, $p->images[0]['height']);
        $this->assertNull($p->images[1]['width']);
        $this->assertSame(4, $p->imagesCount);
    }

    public function test_resource_counts(): void
    {
        $p = $this->parse($this->page('<link rel="stylesheet" href="a.css"><link rel="STYLESHEET" href="b.css"><link rel="icon" href="i.ico"><script src="a.js"></script><script src="b.js"></script><script>inline()</script>', '<img src="x.png">'));

        $this->assertSame(2, $p->scriptsCount);
        $this->assertSame(2, $p->stylesheetsCount);
        $this->assertSame(1, $p->imagesCount);
    }

    public function test_mixed_content_is_counted_on_https_pages_only(): void
    {
        $html = $this->page('<script src="http://cdn.test/a.js"></script><link rel="stylesheet" href="http://cdn.test/a.css">', '<img src="http://cdn.test/i.png"><iframe src="//cdn.test/f"></iframe><img src="https://cdn.test/ok.png"><a href="http://example.com/link">link only</a>');

        $this->assertSame(3, $this->parse($html, 'https://example.com/')->mixedContentCount);
        $this->assertSame(0, $this->parse($html, 'http://example.com/')->mixedContentCount);
    }

    public function test_schema_types_from_json_ld_and_microdata(): void
    {
        $p = $this->parse($this->page('<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Organization"},{"@type":["WebSite","Thing"]}]}</script><script type="application/ld+json">not json</script>', '<div itemscope itemtype="https://schema.org/Product"></div>'));

        $this->assertSame(['Organization', 'WebSite', 'Thing', 'Product'], $p->schemaTypes);
    }

    public function test_meta_refresh_is_recorded_but_not_followed(): void
    {
        $p = $this->parse($this->page('<meta http-equiv="refresh" content="5; url=/moved">'));

        $this->assertSame('https://example.com/moved', $p->metaRefreshUrl);
    }

    public function test_broken_html_still_parses(): void
    {
        $p = $this->parse('<html><head><title>Broken<body><h1>Open heading<p>text <b>bold <a href="/x">link</body>');

        $this->assertNotNull($p);
        $this->assertGreaterThan(0, $p->wordCount);
    }

    public function test_fragment_without_head_or_body(): void
    {
        $p = $this->parse('<h1>Just a heading</h1><p>and a paragraph</p>');

        $this->assertSame(['Just a heading'], $p->h1);
        $this->assertNull($p->title);
        $this->assertSame(6, $p->wordCount);
    }

    public function test_empty_and_whitespace_documents(): void
    {
        $this->assertSame(0, $this->parse('')->wordCount);
        $this->assertNull($this->parse("  \n ")->title);
    }

    public function test_entities_and_utf8_are_decoded(): void
    {
        $p = $this->parse($this->page('<title>Tom &amp; Jerry &eacute;t&eacute; – 日本語</title>', '<p>Caf&eacute; &lt;b&gt; “quotes” ünï</p>'));

        $this->assertSame('Tom & Jerry été – 日本語', $p->title);
        $this->assertStringContainsString('Café <b>', $p->textExcerpt);
    }

    public function test_invalid_utf8_input_does_not_crash(): void
    {
        $p = $this->parse("<html><head><title>Bad \xB1\xFF bytes</title></head><body><p>text</p></body></html>");

        $this->assertNotNull($p->title);
    }

    public function test_hostile_markup_is_stored_as_plain_text(): void
    {
        $p = $this->parse($this->page('<title><script>alert(1)</script>Evil</title>', '<h1>&lt;img src=x onerror=alert(1)&gt;</h1>'));

        // The parser returns data; escaping happens in the views (see the security tests). Nothing is executed or removed here.
        $this->assertIsString($p->title);
        $this->assertSame('<img src=x onerror=alert(1)>', $p->h1[0]);
    }

    public function test_a_page_with_ten_thousand_links_is_parsed_quickly_and_completely(): void
    {
        config(['seo.crawler.max_links_per_page' => 20000]);
        $links = '';
        for ($i = 0; $i < 10000; $i++) {
            $links .= "<a href=\"/p/$i\">Link $i</a>";
        }

        $start = microtime(true);
        $p = $this->parse($this->page('', $links));

        $this->assertCount(10000, $p->links);
        $this->assertLessThan(5.0, microtime(true) - $start);
    }

    public function test_the_link_cap_is_enforced(): void
    {
        config(['seo.crawler.max_links_per_page' => 50]);
        $links = '';
        for ($i = 0; $i < 200; $i++) {
            $links .= "<a href=\"/p/$i\">x</a>";
        }

        $this->assertCount(50, $this->parse($this->page('', $links))->links);
    }

    // ----- Module 4: fingerprint, intro text and readability -----

    private function longEnglish(int $sentences = 20): string
    {
        return '<p>'.str_repeat('The cat sat on the mat. We like to play in the sun. ', $sentences).'</p>';
    }

    public function test_the_parser_adds_a_shingle_signature_intro_text_and_readability(): void
    {
        $p = $this->parse($this->page('<title>T</title>', '<h1>Hi</h1>'.$this->longEnglish()));

        $this->assertCount(64, $p->shingleSignature);
        $this->assertNotNull($p->readability);
        $this->assertGreaterThan(60, $p->readability, 'short words and sentences are easy to read');
        $this->assertLessThanOrEqual(1000, mb_strlen($p->introText));
        $this->assertSame(100, count(preg_split('/\s+/', $p->introText)), 'the first 100 words');
        $this->assertStringStartsWith('Hi The cat sat', $p->introText);
    }

    public function test_readability_is_skipped_for_short_texts_and_other_languages(): void
    {
        $short = $this->parse($this->page('', '<p>The cat sat on the mat.</p>'));
        $urdu = $this->parse('<!DOCTYPE html><html lang="ur"><head></head><body><p>'.str_repeat('یہ ایک آزمائشی جملہ ہے۔ ', 40).'</p></body></html>');

        $this->assertNull($short->readability);
        $this->assertNull($urdu->readability);
        $this->assertCount(64, $urdu->shingleSignature);
        $this->assertGreaterThan(100, $urdu->wordCount);
    }

    public function test_an_empty_page_has_no_signature_or_intro(): void
    {
        $p = $this->parse('<html><head><title>Only a title</title></head><body></body></html>');

        $this->assertNull($p->shingleSignature);
        $this->assertNull($p->introText);
        $this->assertNull($p->readability);
    }

    public function test_pages_without_a_head_and_with_only_images_are_handled(): void
    {
        $noHead = $this->parse('<body><h1>Only a body</h1><p>Some text.</p></body>');
        $images = $this->parse('<html><body><img src="/a.jpg"><img src="/b.jpg" alt=""></body></html>');

        $this->assertNull($noHead->title);
        $this->assertSame(['Only a body'], $noHead->h1);
        $this->assertSame(0, $images->wordCount);
        $this->assertNull($images->shingleSignature);
        $this->assertCount(2, $images->images);
    }

    public function test_identical_text_gives_identical_signatures_regardless_of_markup(): void
    {
        $a = $this->parse($this->page('', '<p>One two three four five six seven eight nine ten.</p>'));
        $b = $this->parse($this->page('<title>Different</title>', '<div><b>One two three</b> four five six <i>seven eight nine ten.</i></div>'));

        $this->assertSame($a->shingleSignature, $b->shingleSignature);
    }
}
