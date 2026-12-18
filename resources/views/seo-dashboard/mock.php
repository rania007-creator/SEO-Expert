<?php

/*
 * MODULE 12 (DASHBOARD) — STATIC FRONTEND SAMPLE DATA (not real: nothing was crawled, synced or aggregated).
 *
 * Returns the `$sd` array that every view in resources/views/seo-dashboard reads. When the Module 12 backend exists (DashboardService reading
 * dashboard_summaries), the controller passes the same shape as `$sd` and the single `$sd ??= require ...` line in index.blade.php is deleted.
 * Shape: docs/MODULE12_FRONTEND.md. Deterministic (no randomness); the same fictional site as the Module 7 to 9 sample data.
 */

use Illuminate\Support\Carbon;

$today = Carbon::now()->startOfDay();
$days = 180; // 90 days shown + 90 days for "compare with previous period"

$daily = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $d = $today->copy()->subDays($i + 1);
    $n = $days - 1 - $i; // 0 = oldest
    $weekday = (int) $d->format('N');
    $weekend = $weekday >= 6 ? 0.78 : 1.0;
    $trend = 1 + $n / 420;
    $wave = 1 + 0.07 * sin($n / 5.3) + 0.04 * sin($n / 2.1);
    $impressions = (int) round(5200 * $trend * $wave * $weekend);
    $ctr = 0.031 + 0.0035 * sin($n / 9) + $n / 20000;
    $clicks = (int) round($impressions * $ctr);
    $daily[] = [
        'date' => $d->format('Y-m-d'),
        'clicks' => $clicks,
        'impressions' => $impressions,
        'ctr' => round($clicks / $impressions * 100, 2),
        'position' => round(14.2 - $n / 40 + 0.5 * sin($n / 6), 1),
        'users' => (int) round($clicks * 0.82),
        'sessions' => (int) round($clicks * 0.97),
    ];
}

return [
    'project' => ['domain' => 'example-shop.com'],
    'meta' => [
        'generated_at' => $today->copy()->subHours(5)->format('Y-m-d\TH:i'),
        'data_through' => $today->copy()->subDay()->format('Y-m-d'),
        'latest_crawl' => $today->copy()->subDays(2)->format('Y-m-d'),
        'sources' => ['crawler' => true, 'search_console' => true, 'analytics' => true],
    ],
    // Question 1: how healthy is the site? Authority has no data source yet, to show the "not available" state with its reason.
    'health' => [
        'score' => 78, 'previous' => 74, 'grade' => 'Good',
        'groups' => [
            ['key' => 'technical', 'label' => 'Technical', 'score' => 84, 'previous' => 81, 'available' => true, 'hint' => 'Crawlability, status codes, redirects, canonicals'],
            ['key' => 'on_page', 'label' => 'On-page', 'score' => 71, 'previous' => 66, 'available' => true, 'hint' => 'Titles, meta descriptions, headings, images'],
            ['key' => 'content', 'label' => 'Content', 'score' => 76, 'previous' => 77, 'available' => true, 'hint' => 'Thin pages, duplicates, readability'],
            ['key' => 'performance', 'label' => 'Performance', 'score' => 82, 'previous' => 79, 'available' => true, 'hint' => 'Page weight and response time from the crawl'],
            ['key' => 'authority', 'label' => 'Authority', 'score' => null, 'previous' => null, 'available' => false, 'hint' => 'Needs a backlink data provider, which is not connected yet'],
        ],
        'history' => [
            ['label' => '8 weeks ago', 'score' => 66], ['label' => '7', 'score' => 67], ['label' => '6', 'score' => 69], ['label' => '5', 'score' => 70],
            ['label' => '4', 'score' => 72], ['label' => '3', 'score' => 73], ['label' => '2', 'score' => 74], ['label' => 'Now', 'score' => 78],
        ],
    ],
    // Question 2: how is organic traffic doing?
    'daily' => $daily,
    // Question 3: what should be fixed first?
    'issues' => [
        'critical' => 4, 'important' => 23, 'opportunity' => 41,
        'top' => [
            ['label' => 'Broken internal links (404)', 'count' => 6, 'severity' => 'critical', 'group' => 'Technical'],
            ['label' => 'Pages blocked from indexing by mistake', 'count' => 2, 'severity' => 'critical', 'group' => 'Technical'],
            ['label' => 'Titles longer than 60 characters', 'count' => 14, 'severity' => 'important', 'group' => 'On-page'],
            ['label' => 'Pages without a meta description', 'count' => 9, 'severity' => 'important', 'group' => 'On-page'],
            ['label' => 'Images without alt text', 'count' => 27, 'severity' => 'opportunity', 'group' => 'On-page'],
            ['label' => 'Pages with fewer than 300 words', 'count' => 11, 'severity' => 'opportunity', 'group' => 'Content'],
        ],
    ],
    // Question 4: where are the keyword wins?
    'keywords' => [
        'ranking' => 1284, 'top3' => 46, 'top10' => 218, 'top20' => 497, 'improving' => 312, 'declining' => 141,
        'quick_wins' => [
            ['keyword' => 'trail running shoes women', 'position' => 7.4, 'impressions' => 8900, 'ctr' => 1.6, 'page' => '/products/trail-shoes', 'gain' => 410],
            ['keyword' => 'waterproof winter jacket', 'position' => 9.1, 'impressions' => 6200, 'ctr' => 1.1, 'page' => '/products/winter-jackets', 'gain' => 330],
            ['keyword' => 'lightweight hiking backpack', 'position' => 6.2, 'impressions' => 5400, 'ctr' => 2.4, 'page' => '/products/backpacks', 'gain' => 255],
            ['keyword' => 'merino wool socks', 'position' => 11.8, 'impressions' => 4100, 'ctr' => 0.7, 'page' => '/products/socks', 'gain' => 210],
            ['keyword' => 'camping stove gas', 'position' => 8.3, 'impressions' => 3600, 'ctr' => 1.3, 'page' => '/products/camping-stoves', 'gain' => 175],
        ],
    ],
    // Question 5: what happened recently?
    'activity' => [
        ['type' => 'action', 'text' => 'Title of /products/trail-shoes changed and verified on the live page', 'at' => $today->copy()->subHours(6)->format('Y-m-d\TH:i')],
        ['type' => 'crawl', 'text' => 'Crawl finished: 842 pages, 4 critical issues', 'at' => $today->copy()->subDays(2)->format('Y-m-d\TH:i')],
        ['type' => 'alert', 'text' => 'Clicks to /products/backpacks fell 34% against the last 4 weeks', 'at' => $today->copy()->subDays(3)->format('Y-m-d\TH:i')],
        ['type' => 'action', 'text' => '3 low-risk meta descriptions approved by Omar Ali', 'at' => $today->copy()->subDays(4)->format('Y-m-d\TH:i')],
        ['type' => 'report', 'text' => 'Monthly report "November 2026" generated', 'at' => $today->copy()->subDays(6)->format('Y-m-d\TH:i')],
        ['type' => 'sync', 'text' => 'Search Console data synced up to yesterday', 'at' => $today->copy()->subHours(5)->format('Y-m-d\TH:i')],
    ],
    // The "example experience" summary tiles.
    'summary' => [
        ['key' => 'pages', 'label' => 'Pages crawled', 'value' => 842, 'hint' => 'In the latest crawl'],
        ['key' => 'issues', 'label' => 'Technical issues', 'value' => 27, 'hint' => 'Critical and important'],
        ['key' => 'ctr', 'label' => 'CTR opportunities', 'value' => 19, 'hint' => 'Pages ranking well with a low CTR'],
        ['key' => 'kw', 'label' => 'Keywords in positions 5–15', 'value' => 236, 'hint' => 'Within reach of page one'],
        ['key' => 'gaps', 'label' => 'Content gaps', 'value' => 14, 'hint' => 'Topics competitors cover'],
        ['key' => 'links', 'label' => 'Internal-link opportunities', 'value' => 33, 'hint' => 'Pages that could link to each other'],
    ],
    // Shown instead of the cards for a project that has nothing yet.
    'next_steps' => [
        ['key' => 'verify', 'title' => 'Verify your website', 'text' => 'Prove that you own the domain with a meta tag or a file.', 'done' => true],
        ['key' => 'crawl', 'title' => 'Run your first crawl', 'text' => 'We read your pages and look for technical and on-page problems.', 'done' => false],
        ['key' => 'google', 'title' => 'Connect Google Search Console', 'text' => 'Adds clicks, impressions, CTR and keyword positions.', 'done' => false],
    ],
];
