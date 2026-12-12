<?php

declare(strict_types=1);

namespace App\Services\Audit;

/**
 * The "suggested fix" templates of the rule-based recommendations (guide M4.7), one per rule code. Placeholders in angle
 * brackets are filled in by a person (or by the AI assistant of Module 8 when it is available).
 */
final class Recommendations
{
    public const TEMPLATES = [
        'HTTP_5XX' => 'Ask your host or developer to check the server log for <page URL> and fix the error that makes it return a 5xx status.',
        'HTTP_4XX' => 'Restore <page URL>, or add a 301 redirect from it to the most relevant live page, then remove the links that point to it.',
        'BROKEN_INTERNAL_LINK' => 'Change every link to <broken URL> so it points to <working URL>, or remove the link.',
        'REDIRECT_LOOP' => 'Change the redirect rules for <page URL> so it ends at one live page instead of redirecting back to itself.',
        'REDIRECT_CHAIN' => 'Redirect <first URL> straight to <final URL> with one 301 redirect, and update links to use <final URL>.',
        'NOINDEX_UNEXPECTED' => 'Remove the noindex directive from <page URL> if it should appear in search, or take it out of the sitemap and links if it should not.',
        'BLOCKED_BY_ROBOTS_UNEXPECTED' => 'Remove the Disallow rule for <page URL> from robots.txt, or remove the page from the sitemap and internal links.',
        'CANONICAL_MISSING' => 'Add <link rel="canonical" href="<page URL>"> to the head of <page URL>.',
        'CANONICAL_TO_OTHER_URL' => 'Point the canonical tag of <page URL> to itself, or merge the page into <canonical URL> and redirect it.',
        'CANONICAL_TARGET_BROKEN' => 'Change the canonical tag of <page URL> to a working page (usually the page itself).',
        'HTTPS_NOT_USED' => 'Install an SSL certificate, redirect every http:// address to its https:// version and update internal links and the sitemap.',
        'MIXED_CONTENT' => 'Change the http:// addresses of images, scripts and styles on <page URL> to https://.',
        'ORPHAN_PAGE' => 'Add a link to <page URL> from <related page>, using the words people would search for as link text.',
        'DEEP_PAGE' => 'Link to <page URL> from a page closer to the home page, such as a menu or a category page.',
        'SITEMAP_MISSING' => 'Create an XML sitemap listing the indexable pages, publish it at /sitemap.xml and add it to robots.txt.',
        'SITEMAP_URL_ERROR' => 'Remove <page URL> from the sitemap, or fix the page so it returns 200 and can be indexed.',
        'ROBOTS_TXT_MISSING' => 'Create /robots.txt with a line "Sitemap: <sitemap URL>" and only the Disallow rules you really need.',
        'DUPLICATE_URL_PARAMS' => 'Link to <clean URL> without tracking parameters and add a canonical tag that points to it.',
        'SLOW_RESPONSE' => 'Enable page caching for <page URL> and check which plugin or query makes the server answer slowly.',
        'LARGE_HTML' => 'Reduce the size of <page URL> by removing unused code and paginating long lists.',
        'TOO_MANY_RESOURCES' => 'Combine or remove scripts, styles and images on <page URL> that the page does not need.',

        'TITLE_MISSING' => 'Add a <title> of 30 to 60 characters to <page URL> that names <page topic> and the main keyword near the start.',
        'TITLE_DUPLICATE' => 'Write a unique title of 30 to 60 characters for <page URL> that describes what is different about <page topic>.',
        'TITLE_TOO_SHORT' => 'Expand the title of <page URL> to 30 to 60 characters: <main keyword> - <benefit or detail> | <brand>.',
        'TITLE_TOO_LONG' => 'Shorten the title of <page URL> to at most 60 characters and keep <main keyword> in the first half.',
        'META_MISSING' => 'Write a unique 120-155 character description that summarizes <page topic> and ends with a reason to click.',
        'META_DUPLICATE' => 'Write a unique 120-155 character description for <page URL> that summarizes <page topic> in its own words.',
        'META_TOO_SHORT' => 'Expand the description of <page URL> to 120-155 characters: say what <page topic> offers and why it is worth visiting.',
        'META_TOO_LONG' => 'Shorten the description of <page URL> to at most 160 characters; put the key message in the first 120.',
        'H1_MISSING' => 'Add one H1 heading at the top of <page URL> that states <page topic> and contains the main keyword.',
        'H1_MULTIPLE' => 'Keep one H1 on <page URL> for <page topic> and change the other H1 headings to H2.',
        'HEADING_SKIP' => 'Change the heading that skips a level on <page URL> to the next level, so the outline reads H1, H2, H3 without gaps.',
        'IMG_ALT_MISSING' => 'Add alt="<short description of what the image shows>" to each meaningful image on <page URL>; use alt="" only for decoration.',
        'IMG_NO_DIMENSIONS' => 'Add width="<pixels>" and height="<pixels>" to each image on <page URL> so the page does not jump while loading.',
        'SCHEMA_MISSING' => 'Add JSON-LD structured data of type <Article | Product | Service | FAQPage | Organization> to <page URL>.',
        'VIEWPORT_MISSING' => 'Add <meta name="viewport" content="width=device-width, initial-scale=1"> to the head of <page URL>.',
        'LOW_INTERNAL_LINKS' => 'Add at least two links to <page URL> from related pages, with link text that names <page topic>.',
        'TARGET_KEYWORD_MISSING_IN_TITLE' => 'Rewrite the title of <page URL> so it contains "<target keyword>" in a natural way, near the start.',
        'TARGET_KEYWORD_MISSING_IN_H1' => 'Rewrite the H1 of <page URL> so it contains "<target keyword>" in a natural way.',
        'THIN_CONTENT' => 'Expand <page URL> to at least 300 words that answer the questions visitors have about <page topic>, or merge it into a stronger page.',
        'DUPLICATE_CONTENT' => 'Keep <original URL> as the main page and 301-redirect <page URL> to it, or rewrite <page URL> with its own content.',
        'NEAR_DUPLICATE_CONTENT' => 'Merge <page URL> with <similar URL>, or rewrite it so it covers a different topic than <similar URL>.',
        'LOW_READABILITY' => 'Rewrite <page URL> with sentences under 20 words and simpler words; add subheadings to break up long paragraphs.',
    ];

    public static function template(string $code, string $title): string
    {
        return self::TEMPLATES[$code] ?? 'Review "'.$title.'" on <page URL> and apply the steps above.';
    }
}
