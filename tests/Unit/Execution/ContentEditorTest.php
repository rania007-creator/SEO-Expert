<?php

declare(strict_types=1);

namespace Tests\Unit\Execution;

use App\Services\Execution\SiteException;
use App\Services\Execution\Support\ContentEditor;
use Tests\TestCase;

/** Guarded body edits: exactly one element changes, everything else stays byte for byte; unclear cases are refused. */
class ContentEditorTest extends TestCase
{
    private function refused(callable $fn, string $kind): void
    {
        try {
            $fn();
            $this->fail('Expected a refusal.');
        } catch (SiteException $e) {
            $this->assertSame($kind, $e->kind, $e->getMessage());
        }
    }

    public function test_link_wraps_the_first_plain_text_occurrence_and_nothing_else(): void
    {
        $html = '<!-- wp:paragraph --><p>Our blue shoes are great. More blue shoes soon.</p><!-- /wp:paragraph -->';
        $out = ContentEditor::addLink($html, '<a href="/shop/blue-shoes">blue shoes</a>');

        $this->assertSame('<!-- wp:paragraph --><p>Our <a href="/shop/blue-shoes">blue shoes</a> are great. More blue shoes soon.</p><!-- /wp:paragraph -->', $out);
    }

    public function test_link_skips_links_headings_shortcodes_scripts_and_comments(): void
    {
        $html = '<h2>blue shoes</h2><p><a href="/x">blue shoes</a></p>[caption]blue shoes[/caption]<script>var a="blue shoes"</script><!-- blue shoes --><p>Buy blue shoes.</p>';
        $out = (string) ContentEditor::addLink($html, '<a href="/shop">blue shoes</a>');

        $this->assertStringEndsWith('<p>Buy <a href="/shop">blue shoes</a>.</p>', $out);
        $this->assertSame(substr($html, 0, strrpos($html, '<p>Buy')), substr($out, 0, strrpos($out, '<p>Buy')));
    }

    public function test_link_respects_word_boundaries_and_keeps_the_original_case(): void
    {
        $out = ContentEditor::addLink('<p>Shoestring. Shoes Shop.</p>', '<a href="/s">shoes</a>');

        $this->assertSame('<p>Shoestring. <a href="/s">Shoes</a> Shop.</p>', $out);
    }

    public function test_link_already_present_is_not_added_again(): void
    {
        $this->assertNull(ContentEditor::addLink('<p>See <a href="https://example.com/shop/">our shop</a>.</p>', '<a href="/shop">shop</a>'));
    }

    public function test_link_with_unicode_and_html_entities(): void
    {
        $out = ContentEditor::addLink('<p>Fish &amp; chips and crème brûlée 🍮 today.</p>', '<a href="/menu?a=1&amp;b=2">crème brûlée</a>');
        $this->assertSame('<p>Fish &amp; chips and <a href="/menu?a=1&amp;b=2">crème brûlée</a> 🍮 today.</p>', $out);

        $out = ContentEditor::addLink('<p>Fish &amp; chips today.</p>', '<a href="/f">Fish &amp; chips</a>');
        $this->assertSame('<p><a href="/f">Fish &amp; chips</a> today.</p>', $out);
    }

    public function test_link_not_found_or_malformed_is_refused(): void
    {
        $this->refused(fn () => ContentEditor::addLink('<p>Nothing here.</p>', '<a href="/s">blue shoes</a>'), SiteException::NOT_FOUND);
        $this->refused(fn () => ContentEditor::addLink('<p>x</p>', 'blue shoes'), SiteException::INVALID);
        $this->refused(fn () => ContentEditor::addLink('<p>x</p>', '<a href="javascript:alert(1)">x</a>'), SiteException::INVALID);
    }

    public function test_image_alt_is_set_on_the_single_image_without_one(): void
    {
        $html = '<p><img src="/a.jpg" alt="Logo"><img src="/b.jpg" class="w"></p>';
        $out = ContentEditor::setImageAlt($html, 'Red "running" shoe');

        $this->assertSame('<p><img src="/a.jpg" alt="Logo"><img alt="Red &quot;running&quot; shoe" src="/b.jpg" class="w"></p>', $out);
    }

    public function test_image_alt_already_applied_missing_or_ambiguous(): void
    {
        $this->assertNull(ContentEditor::setImageAlt('<img src="/a.jpg" alt="Red shoe">', 'Red shoe'));
        $this->refused(fn () => ContentEditor::setImageAlt('<img src="/a.jpg" alt="x">', 'Red shoe'), SiteException::NOT_FOUND);
        $this->refused(fn () => ContentEditor::setImageAlt('<img src="/a.jpg"><img src="/b.jpg">', 'Red shoe'), SiteException::AMBIGUOUS);
    }

    public function test_heading_is_replaced_only_in_the_single_h1(): void
    {
        $html = '<!-- wp:heading {"level":1} --><h1 class="t">Old &amp; tired</h1><!-- /wp:heading --><h2>Keep</h2>';

        $this->assertSame('<!-- wp:heading {"level":1} --><h1 class="t">New &amp; better</h1><!-- /wp:heading --><h2>Keep</h2>', ContentEditor::replaceH1($html, 'New & better'));
        $this->assertNull(ContentEditor::replaceH1($html, '  old & TIRED '));
        $this->assertSame(1, ContentEditor::h1Count($html));
    }

    public function test_heading_cases_that_are_refused(): void
    {
        $this->refused(fn () => ContentEditor::replaceH1('<h2>x</h2>', 'New'), SiteException::NOT_FOUND);
        $this->refused(fn () => ContentEditor::replaceH1('<h1>a</h1><h1>b</h1>', 'New'), SiteException::AMBIGUOUS);
        $this->refused(fn () => ContentEditor::replaceH1('<h1>Big <em>sale</em></h1>', 'New'), SiteException::UNSUPPORTED);
    }

    public function test_oversized_bodies_are_never_edited(): void
    {
        config(['website_execution.max_content_kb' => 1]);

        $this->refused(fn () => ContentEditor::addLink('<p>'.str_repeat('shoes ', 400).'</p>', '<a href="/s">shoes</a>'), SiteException::UNSUPPORTED);
    }

    public function test_excerpt_shows_the_area_around_the_change(): void
    {
        $a = str_repeat('a', 300).'OLD'.str_repeat('b', 300);
        $b = str_repeat('a', 300).'NEW'.str_repeat('b', 300);

        $this->assertStringContainsString('OLD', ContentEditor::excerpt($a, $b));
        $this->assertStringContainsString('NEW', ContentEditor::excerpt($b, $a));
        $this->assertLessThan(260, mb_strlen(ContentEditor::excerpt($a, $b)));
    }
}
