<?php

declare(strict_types=1);

namespace App\Services\OnPage;

use App\Enums\SearchIntent;
use App\Models\Page;
use App\Services\Audit\Rules\HeadingSkipRule;
use App\Services\Content\IntentClassifier;
use App\Services\Content\Keywords;

/**
 * The SEO checklist of one page (guide M4.5): at least 15 checks, each pass | warn | fail (or na when it does not apply),
 * with the value found, what is expected and a plain-language explanation. The page's SEO score is the weighted share of the
 * applicable checks: pass counts fully, warn counts half (config seo.onpage.warn_credit), fail counts nothing.
 */
class PageAnalyzer
{
    public const PASS = 'pass';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const NA = 'na';

    public function __construct(private IntentClassifier $intents, private HeadingSkipRule $headingSkip) {}

    /**
     * @param  array{images: int, missing_alt: int, no_dimensions: int}  $images
     * @return list<array{key: string, label: string, status: string, value: string, expected: string, explanation: string, weight: int}>
     */
    public function checklist(Page $page, SiteContext $site, array $images): array
    {
        $title = trim((string) $page->title);
        $meta = trim((string) $page->meta_description);
        $titleLen = mb_strlen($title);
        $metaLen = mb_strlen($meta);
        [$tMin, $tMax] = [(int) $site->threshold('title_min'), (int) $site->threshold('title_max')];
        [$mMin, $mMax] = [(int) $site->threshold('meta_min'), (int) $site->threshold('meta_max')];
        $thin = (int) $site->threshold('thin_words');
        $headings = (array) $page->headings;
        $h1Text = implode(' ', array_map('strval', (array) $page->h1));
        $keyword = Keywords::forPage($page->target_keyword, $page->url, $site->projectKeywords);
        $normTitle = mb_strtolower($title);
        $normMeta = mb_strtolower($meta);
        $dupTitle = $page->is_indexable && isset($site->duplicateTitles[$normTitle]);
        $dupMeta = $page->is_indexable && isset($site->duplicateMeta[$normMeta]);
        $skip = $this->headingSkip->firstSkip($headings);
        $words = (int) $page->word_count;
        $internalLinks = (int) $page->outbound_internal;
        $minInbound = (int) $site->threshold('low_inbound_links');
        $selfCanonical = $page->canonical_url === null || $page->canonical_url === $page->url;

        $c = [];
        $add = function (string $key, string $label, string $status, string $value, string $expected, string $explanation) use (&$c): void {
            $c[] = ['key' => $key, 'label' => $label, 'status' => $status, 'value' => $value, 'expected' => $expected, 'explanation' => $explanation,
                'weight' => (int) config('seo.onpage.check_weights.'.$key, 1)];
        };

        // Title and description
        $add('title_length', __('Title length'),
            $title === '' ? self::FAIL : ($titleLen < $tMin || $titleLen > $tMax ? self::WARN : self::PASS),
            $title === '' ? __('No title') : __(':n characters', ['n' => $titleLen]), __(':min to :max characters', ['min' => $tMin, 'max' => $tMax]),
            __('The title is the headline in search results. Too short wastes space, too long is cut off.'));
        $add('title_unique', __('Title is unique'),
            $title === '' ? self::NA : ($dupTitle ? self::FAIL : self::PASS),
            $title === '' ? '—' : ($dupTitle ? __('Shared with other pages') : __('Unique')), __('Used by this page only'),
            __('Pages with the same title compete with each other and look identical in search results.'));
        $add('meta_length', __('Meta description'),
            $meta === '' ? self::FAIL : ($metaLen < $mMin || $metaLen > $mMax ? self::WARN : self::PASS),
            $meta === '' ? __('No description') : __(':n characters', ['n' => $metaLen]), __(':min to :max characters', ['min' => $mMin, 'max' => $mMax]),
            __('The description is the text under the title in search results. It decides whether people click.'));
        $add('meta_unique', __('Description is unique'),
            $meta === '' ? self::NA : ($dupMeta ? self::FAIL : self::PASS),
            $meta === '' ? '—' : ($dupMeta ? __('Shared with other pages') : __('Unique')), __('Used by this page only'),
            __('A repeated description gives search engines no reason to show one page over another.'));

        // Headings
        $h1 = (int) $page->h1_count;
        $add('h1', __('Main heading (H1)'), $h1 === 1 ? self::PASS : ($h1 === 0 ? self::FAIL : self::WARN),
            __(':n H1 heading(s)', ['n' => $h1]), __('Exactly one'), __('The H1 states the topic of the page for visitors and search engines.'));
        $add('heading_outline', __('Heading outline'), $headings === [] ? self::FAIL : ($skip === null ? self::PASS : self::WARN),
            $headings === [] ? __('No headings') : ($skip === null ? __(':n headings, no gaps', ['n' => count($headings)]) : 'H'.$skip['from'].' → H'.$skip['to']),
            __('Levels in order, without gaps'), __('Headings form the outline of the page. Skipped levels break it for screen readers and search engines.'));

        // Keyword usage (only when the page has a target keyword)
        $kw = fn (bool $ok, string $where) => $keyword === null ? self::NA : ($ok ? self::PASS : self::FAIL);
        $kwValue = fn (bool $ok) => $keyword === null ? __('No target keyword') : ($ok ? __('Found') : __('Not found'));
        $kwExpected = $keyword === null ? __('Set a target keyword') : '“'.$keyword.'”';
        $inTitle = $keyword !== null && Keywords::appearsIn($keyword, $title);
        $inH1 = $keyword !== null && Keywords::appearsIn($keyword, $h1Text);
        $inIntro = $keyword !== null && Keywords::appearsIn($keyword, (string) $page->intro_text);
        $inUrl = $keyword !== null && Keywords::appearsInUrl($keyword, $page->url);
        $add('keyword_title', __('Keyword in title'), $kw($inTitle, 'title'), $kwValue($inTitle), $kwExpected, __('The title is the strongest on-page signal for the topic of a page.'));
        $add('keyword_h1', __('Keyword in H1'), $kw($inH1, 'h1'), $kwValue($inH1), $kwExpected, __('The main heading should name what the page is about.'));
        $add('keyword_intro', __('Keyword in the first 100 words'), $kw($inIntro, 'intro'), $kwValue($inIntro), $kwExpected, __('Mentioning the keyword early confirms the topic to readers and search engines.'));
        $add('keyword_url', __('Keyword in the address'), $kw($inUrl, 'url'), $kwValue($inUrl), $kwExpected, __('A short address that contains the keyword is easier to understand and share.'));

        // Content depth
        $median = $site->medianWords;
        $depthStatus = $words < $thin ? self::FAIL : ($median > 0 && $words < $median * (float) config('seo.onpage.median_word_share') ? self::WARN : self::PASS);
        $add('content_depth', __('Content depth'), $depthStatus, __(':n words (site median :m)', ['n' => number_format($words), 'm' => number_format($median)]),
            __('At least :n words', ['n' => $thin]), __('Thin pages rarely satisfy a search. Compare the page with the typical length on your site.'));
        $dup = $page->is_indexable && $page->content_hash !== null && isset($site->duplicateContent[mb_strtolower($page->content_hash)]);
        $add('duplicate_content', __('Unique content'), $page->content_hash === null ? self::NA : ($dup ? self::FAIL : self::PASS),
            $dup ? __('Same text as another page') : __('Unique'), __('Text used by this page only'), __('Identical pages split ranking strength; search engines show only one of them.'));

        // Links
        $add('internal_links', __('Internal links'), $page->inbound_links >= $minInbound && $internalLinks > 0 ? self::PASS : ($page->inbound_links === 0 && $page->depth > 0 ? self::FAIL : self::WARN),
            __(':in link(s) in, :out link(s) out', ['in' => $page->inbound_links, 'out' => $internalLinks]), __('At least :n in and one out', ['n' => $minInbound]),
            __('Internal links pass importance to the page and let visitors move on.'));
        $add('external_links', __('External links'), self::PASS, __(':n external link(s)', ['n' => $page->outbound_external]), __('Optional'),
            __('Links to trustworthy sources can help readers; there is no required number.'));

        // Images
        $coverage = $images['images'] === 0 ? null : (int) round(100 * ($images['images'] - $images['missing_alt']) / $images['images']);
        $add('image_alt', __('Image alt text'), $coverage === null ? self::NA : ($coverage === 100 ? self::PASS : ($coverage >= 50 ? self::WARN : self::FAIL)),
            $coverage === null ? __('No images') : __(':p% of :n image(s) have alt text or are decorative', ['p' => $coverage, 'n' => $images['images']]), __('Every meaningful image'),
            __('Alt text describes images to people who cannot see them and to image search.'));

        // Technical page facts
        $schema = (array) $page->schema_types;
        $add('schema', __('Structured data'), $schema === [] ? self::WARN : self::PASS, $schema === [] ? __('None') : implode(', ', array_slice($schema, 0, 5)), __('Schema.org markup that fits the page'),
            __('Structured data helps search engines understand the page and can unlock rich results.'));
        $add('canonical', __('Canonical tag'), $page->canonical_url === null ? self::WARN : ($selfCanonical ? self::PASS : self::FAIL),
            $page->canonical_url === null ? __('Not set') : ($selfCanonical ? __('Points to itself') : __('Points to another address')), __('Points to this page'),
            __('The canonical tag tells search engines which address is the main one.'));
        $add('indexable', __('Can be indexed'), $page->is_indexable ? self::PASS : self::FAIL,
            $page->is_indexable ? __('Yes') : __('No (noindex or canonical to another page)'), __('Yes, for pages that should rank'), __('A page that cannot be indexed will never appear in search results.'));
        $add('viewport', __('Mobile viewport'), $page->has_viewport ? self::PASS : self::FAIL, $page->has_viewport ? __('Set') : __('Missing'), __('Viewport meta tag'),
            __('Without the viewport tag phones show a tiny desktop page.'));

        // Readability (English text only) and search intent
        $minRead = (int) $site->threshold('min_readability');
        $add('readability', __('Readability'), $page->readability === null ? self::NA : ($page->readability >= $minRead ? self::PASS : self::WARN),
            $page->readability === null ? __('Not measured (English pages with enough text only)') : __('Reading ease :n', ['n' => $page->readability]), __(':n or higher', ['n' => $minRead]),
            __('Short sentences and simple words are easier to read. 60 to 70 is plain English.'));
        $intent = $this->intentOf($page, $keyword, $site);
        $add('search_intent', __('Search intent'), $intent === null ? self::NA : self::PASS, $intent === null ? __('Not clear') : $intent->label(),
            __('A clear intent that matches the page'), __('What the visitor wants: to learn, compare, buy, find a place or reach a site.'));

        return $c;
    }

    /** The intent of the page's main keyword, otherwise of its title. */
    public function intentOf(Page $page, ?string $keyword, SiteContext $site): ?SearchIntent
    {
        $text = $keyword ?? trim((string) $page->title);

        return $text === '' ? null : $this->intents->classify($text, IntentClassifier::contextFor($site->project));
    }

    /**
     * Page score 0-100: weighted share of the applicable checks. Null when no check applies.
     *
     * @param  list<array{status: string, weight: int}>  $checks
     */
    public function score(array $checks): ?int
    {
        $total = 0.0;
        $earned = 0.0;
        $warn = (float) config('seo.onpage.warn_credit');
        foreach ($checks as $check) {
            if ($check['status'] === self::NA) {
                continue;
            }
            $total += $check['weight'];
            $earned += $check['weight'] * match ($check['status']) {
                self::PASS => 1.0,
                self::WARN => $warn,
                default => 0.0,
            };
        }

        return $total > 0 ? (int) round(100 * $earned / $total) : null;
    }
}
