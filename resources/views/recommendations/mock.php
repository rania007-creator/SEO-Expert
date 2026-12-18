<?php

/*
 * MODULE 8 — STATIC FRONTEND SAMPLE DATA (not real: no LLM was called, no recommendation was generated, nothing was analysed).
 *
 * Returns the `$ai` array that every view in resources/views/recommendations reads. When the Module 8 backend exists, the controller
 * passes the same shape as `$ai` and the single `$ai ??= require ...` line in index.blade.php is deleted. Shape: docs/MODULE8_FRONTEND.md.
 * Everything is deterministic and uses the same fictional site as the Module 7 sample data.
 */

use Illuminate\Support\Carbon;

$today = Carbon::today();
$ago = fn (int $d) => $today->copy()->subDays($d)->toDateString();

$categories = ['technical' => 'Technical SEO', 'onpage' => 'On-page', 'content' => 'Content', 'links' => 'Internal links', 'keywords' => 'Keywords'];
$sources = ['audit' => 'Site audit', 'onpage' => 'On-page analysis', 'keyword_gap' => 'Keyword gap', 'content_gap' => 'Content gap', 'search_console' => 'Search Console'];

// [title, category, priority, impact, effort, confidence, status, source, url, problem, why, steps, evidence, ai (true = written by the model, false = template fallback)]
$seed = [
    ['Add a meta description to the 14 product pages that have none', 'onpage', 'high', 'high', 'low', 92, 'new', 'onpage', '/products/trail-shoes', 'Fourteen product pages have no meta description, so search engines choose a random snippet.', 'A written description lifts the click-through rate from results pages and is cheap to fix.', ['Export the 14 pages from the On-page report.', 'Write a 140–155 character description that names the product and one benefit.', 'Add a call to action and the primary keyword once.', 'Publish and re-crawl to confirm.'], ['14 of 62 crawled pages have an empty description', 'Average CTR of these pages: 1.9% (site average 3.4%)'], false],
    ['Fix the redirect chain from /shoes to /footwear/trail', 'technical', 'high', 'medium', 'low', 88, 'new', 'audit', '/shoes', 'The URL passes through three redirects before the final page loads.', 'Every extra hop slows the page and leaks link value.', ['Point /shoes straight to /footwear/trail with one 301.', 'Update internal links that still use /shoes.', 'Re-crawl and confirm a single hop.'], ['3 hops detected: /shoes → /shoes/ → /footwear → /footwear/trail', '27 internal links use the old URL'], false],
    ['Write a guide for "best trail running shoes for wide feet"', 'content', 'high', 'high', 'high', 81, 'accepted', 'keyword_gap', '(new page)', 'Two competitors rank in the top 10 for this keyword and you have no page about it.', 'It is a commercial-intent keyword close to your product range, so it can bring buyers.', ['Create a comparison guide with 6–8 models and a sizing section.', 'Answer the questions competitors answer (fit, grip, break-in).', 'Link to the matching product categories.', 'Add Product and FAQ schema.'], ['PeakMile #3, Hike Haven #8, you: not ranking', 'Intent: commercial (rule-based label)'], true],
    ['Expand the marathon training plan to cover the 16-week schedule', 'content', 'medium', 'high', 'medium', 74, 'new', 'content_gap', '/guides/marathon-training', 'Your page stops at week 8 while the pages ranking above you publish the full schedule.', 'Thin coverage keeps the page at position 61 for a 12,100-search keyword.', ['Add weeks 9–16 with long-run distances.', 'Add a taper section and race-week checklist.', 'Add a downloadable PDF plan.'], ['Your page: 940 words; top 3 pages: 2,400–3,100 words', 'Position 61 for "marathon training plan 16 weeks"'], true],
    ['Improve the title tags of the five trail pages that start with the brand name', 'onpage', 'medium', 'medium', 'low', 79, 'new', 'onpage', '/trail', 'The brand comes first, pushing the keyword to the end where it gets cut off.', 'Titles over about 60 characters are truncated in results.', ['Move the keyword to the front.', 'Keep the title under 60 characters.', 'Put the brand name last.'], ['5 titles longer than 62 characters', 'Impressions are high (8.4k) but CTR is 2.1%'], false],
    ['Link the shin splints article from the running shoe guides', 'links', 'medium', 'medium', 'low', 70, 'accepted', 'audit', '/injuries/shin-splints', 'The article has two internal links although it is among your most visited pages.', 'More internal links pass authority and help visitors find related help.', ['Add a contextual link from each of the three shoe guides.', 'Use descriptive anchor text.', 'Check that no link points to a redirected URL.'], ['2 inbound internal links', '1,240 clicks in the last 28 days'], true],
    ['Add FAQ schema to the shoe-care guide', 'onpage', 'low', 'low', 'low', 66, 'done', 'onpage', '/care/clean-running-shoes', 'The guide answers five questions but has no structured data.', 'FAQ markup can earn a richer result.', ['Add FAQPage JSON-LD for the five questions.', 'Validate with a schema checker.'], ['5 question headings found', 'No JSON-LD on the page'], false],
    ['Target "how to clean running shoes" with a dedicated article', 'keywords', 'medium', 'medium', 'medium', 63, 'new', 'keyword_gap', '(new page)', 'Two competitors rank for this informational keyword (8,100 searches) and you do not.', 'It attracts shoppers early and supports your care products.', ['Write a step-by-step article with photos.', 'Link to your care products.', 'Add HowTo schema.'], ['PeakMile #10, Sole Works #2', 'Your best related page ranks 53 for a different keyword'], true],
    ['Compress the 9 hero images above 400 KB', 'technical', 'medium', 'medium', 'low', 85, 'new', 'audit', '/', 'Nine images are larger than 400 KB and delay the largest paint.', 'Large images are the most common reason for a slow LCP.', ['Convert to WebP or AVIF.', 'Set width and height attributes.', 'Lazy-load images below the fold.'], ['Total image weight 6.2 MB on the home page', 'LCP 3.8 s (target 2.5 s)'], false],
    ['Refresh the 2022 hiking boots comparison', 'content', 'low', 'medium', 'medium', 58, 'dismissed', 'search_console', '/guides/hiking-boots', 'Clicks fell 34% over six months and the page mentions models that are no longer sold.', 'Outdated pages lose rankings to fresher ones.', ['Replace discontinued models.', 'Update prices and photos.', 'Change the published date.'], ['Clicks 28d: 410 (previous period 620)', 'Last updated 2022-09'], true],
    ['Find and fix 6 pages with two H1 headings', 'onpage', 'low', 'low', 'low', 90, 'new', 'onpage', '/category/accessories', 'Six pages have two H1 elements, which blurs the main topic.', 'A single clear H1 helps search engines and screen readers.', ['Keep one H1 that names the page topic.', 'Turn the second one into an H2.'], ['6 pages affected', 'Template: category-page.blade'], false],
    ['Add internal links from blog posts to the trail shoe category', 'links', 'high', 'high', 'low', 77, 'new', 'audit', '/category/trail-shoes', 'The category that earns the most revenue has 4 internal links.', 'Money pages need links from the content that attracts visitors.', ['Link from the 8 trail articles listed in the Internal linking tab.', 'Use varied, descriptive anchors.'], ['4 inbound links vs 31 for the blog index', '8 relevant articles have no link to it'], true],
];
$recommendations = [];
foreach ($seed as $i => [$title, $cat, $prio, $impact, $effort, $conf, $status, $src, $url, $problem, $why, $steps, $evidence, $ai]) {
    $recommendations[] = ['id' => $i + 1, 'title' => $title, 'category' => $cat, 'priority' => $prio, 'impact' => $impact, 'effort' => $effort, 'confidence' => $conf, 'status' => $status,
        'source' => $src, 'url' => $url, 'problem' => $problem, 'why' => $why, 'steps' => $steps, 'evidence' => $evidence, 'ai' => $ai, 'created' => $ago(1 + $i % 6)];
}

// [source url, source title, target url, target title, anchor, reason, relevance, status]
$linkSeed = [
    ['/blog/trail-shoe-grip-explained', 'Trail shoe grip explained', '/category/trail-shoes', 'Trail shoes', 'trail running shoes', 'The article names the product type three times and has no link to the category.', 94, 'suggested'],
    ['/blog/trail-running-for-beginners', 'Trail running for beginners', '/category/trail-shoes', 'Trail shoes', 'a good pair of trail shoes', 'Beginners are told to buy shoes but are not shown where.', 91, 'suggested'],
    ['/blog/night-running-gear-checklist', 'Night running gear checklist', '/products/headlamp-pro', 'Headlamp Pro', 'headlamp', 'The checklist recommends a headlamp that you sell.', 88, 'suggested'],
    ['/injuries/plantar-fasciitis', 'Plantar fasciitis and running', '/category/insoles', 'Insoles', 'supportive insoles', 'Insoles are the first treatment the article lists.', 86, 'accepted'],
    ['/guides/marathon-training', 'Marathon training plan', '/injuries/shin-splints', 'Shin splints: causes and fixes', 'avoiding shin splints', 'Training load is the main cause of shin splints.', 82, 'suggested'],
    ['/care/clean-running-shoes', 'Clean running shoes', '/products/shoe-cleaning-kit', 'Shoe cleaning kit', 'cleaning kit', 'Readers who clean shoes need the products.', 80, 'suggested'],
    ['/blog/hydration-vests-compared', 'Hydration vests compared', '/guides/ultra-marathon-packing-list', 'Ultra marathon packing list', 'ultra packing list', 'Both pages target ultra runners; the vest article does not link the list.', 77, 'dismissed'],
    ['/blog/5k-to-10k-plan', '5K to 10K plan', '/guides/marathon-training', 'Marathon training plan', 'moving up to a marathon', 'Natural next step for runners who finish the plan.', 73, 'suggested'],
    ['/blog/trail-vs-road-shoes', 'Trail vs road shoes', '/category/road-shoes', 'Road shoes', 'road running shoes', 'The comparison covers road shoes without linking them.', 71, 'suggested'],
    ['/guides/hiking-boots', 'Hiking boots comparison', '/blog/layering-for-winter-hiking', 'Layering for winter hiking', 'what to wear above the boots', 'Both target winter hikers.', 62, 'suggested'],
];
$links = [];
foreach ($linkSeed as $i => [$su, $st, $tu, $tt, $anchor, $reason, $rel, $status]) {
    $links[] = ['id' => $i + 1, 'source_url' => $su, 'source_title' => $st, 'target_url' => $tu, 'target_title' => $tt, 'anchor' => $anchor, 'reason' => $reason, 'relevance' => $rel, 'status' => $status];
}

// [keyword, rule-based intent, AI intent, AI confidence, reason, status]
$intentSeed = [
    ['best trail running shoes for wide feet', 'commercial', 'commercial', 93, 'Comparison wording ("best") and a product attribute.', 'confirmed'],
    ['how to clean running shoes', 'informational', 'informational', 97, 'A how-to question with no product named.', 'confirmed'],
    ['trail running shoe grip lugs', 'informational', 'informational', 84, 'Asks what lugs are and how they work.', 'pending'],
    ['waterproof hiking boots women', 'transactional', 'commercial', 72, 'Looks like early product research rather than ready-to-buy wording.', 'pending'],
    ['half marathon pace chart', 'informational', 'informational', 89, 'Searchers want a reference table.', 'pending'],
    ['trailforge pricing', 'navigational', 'transactional', 61, 'Brand name plus "pricing" usually leads to a purchase decision.', 'pending'],
    ['plantar fasciitis running shoes', 'commercial', 'commercial', 90, 'Problem-driven product search.', 'confirmed'],
    ['shin splints running treatment', 'informational', 'informational', 95, 'Asks for treatment advice.', 'pending'],
    ['buy hydration vest', 'transactional', 'transactional', 98, '"Buy" shows purchase intent.', 'confirmed'],
    ['running watch vs phone', 'commercial', 'informational', 58, 'Compares options without naming products; may be a learning query.', 'pending'],
];
$intents = [];
foreach ($intentSeed as $i => [$kw, $rule, $aiIntent, $conf, $reason, $status]) {
    $intents[] = ['id' => $i + 1, 'keyword' => $kw, 'rule' => $rule, 'ai' => $aiIntent, 'confidence' => $conf, 'reason' => $reason, 'status' => $status, 'final' => $status === 'confirmed' ? $aiIntent : null];
}

// Sample brief pieces the Content Assistant fills in (the real assistant would ask the model).
$assistant = [
    'content_types' => ['blog_post' => 'Blog post', 'guide' => 'Guide', 'landing_page' => 'Landing page', 'comparison' => 'Comparison', 'faq' => 'FAQ page'],
    'tones' => ['clear' => 'Clear and practical', 'friendly' => 'Friendly', 'expert' => 'Expert', 'concise' => 'Concise'],
    'lengths' => ['short' => 'Short (about 800 words)', 'medium' => 'Medium (about 1,500 words)', 'long' => 'Long (about 2,500 words)'],
    'examples' => ['best trail running shoes for wide feet', 'how to clean running shoes', 'marathon training plan 16 weeks'],
    'link_pool' => [
        ['url' => '/category/trail-shoes', 'title' => 'Trail shoes'], ['url' => '/guides/marathon-training', 'title' => 'Marathon training plan'],
        ['url' => '/care/clean-running-shoes', 'title' => 'Clean running shoes'], ['url' => '/injuries/shin-splints', 'title' => 'Shin splints: causes and fixes'],
        ['url' => '/category/insoles', 'title' => 'Insoles'],
    ],
];

return [
    'meta' => ['generated' => $ago(0), 'ai_enabled' => true, 'provider' => 'Anthropic (Claude)', 'model' => 'sample model name', 'monthly_limit' => 200, 'used' => 64, 'resets' => $today->copy()->endOfMonth()->toDateString(),
        'fallback_count' => 6, 'last_run' => $ago(0)],
    'project' => ['domain' => 'example-shop.com'],
    'categories' => $categories,
    'sources' => $sources,
    'priorities' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
    'levels' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'],
    'statuses' => ['new' => 'New', 'accepted' => 'Accepted', 'done' => 'Done', 'dismissed' => 'Dismissed'],
    'intent_labels' => ['informational' => 'Informational', 'commercial' => 'Commercial', 'transactional' => 'Transactional', 'navigational' => 'Navigational'],
    'recommendations' => $recommendations,
    'links' => $links,
    'intents' => $intents,
    'assistant' => $assistant,
    'usage' => [
        'weeks' => [$ago(35), $ago(28), $ago(21), $ago(14), $ago(7), $ago(0)],
        'requests' => [9, 14, 11, 12, 10, 8],
        'by_feature' => ['Recommendations' => 31, 'Content assistant' => 17, 'Internal linking' => 9, 'Intent labelling' => 7],
    ],
];
