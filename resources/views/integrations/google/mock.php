<?php

/*
 * MODULE 5 — STATIC FRONTEND SAMPLE DATA (not real, not from Google).
 *
 * Returns the `$google` array that every view in resources/views/integrations/google reads. When the Module 5 backend exists,
 * the controller passes the same shape as `$google` and the single `$google ??= require ...` line in index.blade.php is deleted.
 * The shape is documented in docs/MODULE5_FRONTEND.md. Everything is deterministic (seeded) so reloads look the same.
 */

use Illuminate\Support\Carbon;

mt_srand(505);

$end = Carbon::today()->subDays(2);          // Search Console data lags about two days (spec M5.7)
$days = 120;
$pick = fn (int $lo, int $hi) => mt_rand($lo, $hi);

// ---- Daily series (Search Console) ------------------------------------------------------------------------------------
$daily = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $d = $end->copy()->subDays($i);
    $weekend = $d->isWeekend() ? 0.72 : 1.0;
    $trend = 1 + (($days - $i) / $days) * 0.35;
    $impr = (int) round((3600 + $pick(-350, 350)) * $weekend * $trend);
    $ctr = (0.031 + $pick(-40, 40) / 10000) * (1 + (($days - $i) / $days) * 0.1);
    $daily[] = [
        'date' => $d->toDateString(),
        'clicks' => (int) round($impr * $ctr),
        'impressions' => $impr,
        'position' => round(14.2 - (($days - $i) / $days) * 1.6 + $pick(-30, 30) / 100, 1),
    ];
}

// ---- Dimension rows: values are for a 28-day window; the UI scales them to the selected range ---------------------------
$row = function (string $label, int $clicks, int $impr, float $pos, array $extra = []) use ($pick) {
    $drift = $pick(-18, 26) / 100;
    $prevClicks = max(1, (int) round($clicks / (1 + $drift)));
    $prevImpr = max(1, (int) round($impr / (1 + $pick(-12, 18) / 100)));

    return ['label' => $label, 'clicks' => $clicks, 'impressions' => $impr, 'position' => $pos,
        'prev_clicks' => $prevClicks, 'prev_impressions' => $prevImpr, 'prev_position' => round($pos + $pick(-18, 18) / 10, 1)] + $extra;
};

$queries = [];
foreach ([
    ['running shoes for flat feet', 412, 6100, 4.2], ['best trail running shoes 2026', 365, 9800, 6.8], ['example shop discount code', 340, 1900, 1.3],
    ['how to choose running shoes', 288, 7400, 7.9], ['waterproof hiking boots', 251, 8800, 9.4], ['buy running shoes online', 233, 5200, 5.1],
    ['marathon training plan beginners', 214, 12100, 11.6], ['cushioned running shoes', 198, 4700, 6.2], ['example shop returns policy', 176, 820, 1.1],
    ['trail vs road running shoes', 161, 6600, 8.7], ['running socks merino', 149, 3900, 5.8], ['lightweight hiking backpack', 137, 7100, 12.4],
    ['how long do running shoes last', 126, 9300, 8.1], ['carbon plate running shoes', 118, 5400, 10.2], ['zero drop shoes', 109, 6100, 13.5],
    ['örtliche laufschuhe kaufen', 96, 1500, 6.9], ['best running shoes 👟', 88, 2100, 7.3], ['trail running gear checklist', 83, 4300, 9.9],
    ['running shoe size guide', 77, 3300, 6.4], ['example shop reviews', 72, 640, 2.2], ['stability running shoes', 66, 4100, 11.1],
    ['women’s running shoes sale', 61, 5800, 14.2], ['how to lace running shoes', 54, 7600, 15.8], ['gore-tex trail shoes', 49, 2900, 12.0],
    ['kids running shoes', 41, 3700, 17.4], ['running shoes vs walking shoes', 36, 4900, 18.9],
] as [$q, $c, $i, $p]) {
    $queries[] = $row($q, $c, $i, $p);
}

$pageRows = [];
foreach ([
    ['/', 705, 14200, 5.4, true, null], ['/running-shoes/', 612, 17800, 6.1, true, null], ['/blog/how-to-choose-running-shoes/', 498, 15100, 7.7, true, null],
    ['/trail-running/best-trail-shoes-2026/', 441, 13900, 6.9, true, null], ['/hiking/waterproof-boots/', 305, 10200, 9.1, true, null],
    ['/blog/marathon-training-plan/', 262, 14800, 11.2, true, null], ['/returns/', 188, 1300, 1.5, true, null], ['/running-shoes/flat-feet/', 176, 3900, 4.8, true, null],
    ['/blog/running-socks-guide/', 133, 4100, 6.2, true, null], ['/hiking/backpacks/', 121, 7800, 12.6, true, null],
    ['/sale/women-running/', 94, 5600, 14.0, true, null], ['/blog/zero-drop-shoes-explained/', 82, 6400, 13.2, true, null],
    ['/old-landing/spring-campaign/', 47, 3900, 15.9, true, 'noindex'], ['/blog/lacing-techniques/', 41, 7200, 16.3, true, null],
    ['/kids/running-shoes/', 33, 3600, 17.0, true, null], ['/outlet/clearance/', 12, 2800, 24.7, false, null],
    ['/blog/shoe-size-chart/', 9, 3100, 22.3, false, null], ['/tag/shoes/', 4, 1900, 31.2, true, 'duplicate'],
] as [$path, $c, $i, $p, $crawled, $problem]) {
    $pageRows[] = $row('https://example-shop.com'.$path, $c, $i, $p, ['crawled' => $crawled, 'problem' => $problem]);
}

$countries = [];
foreach ([['USA', 'United States', 1640, 41000, 8.1], ['GBR', 'United Kingdom', 520, 13900, 7.6], ['CAN', 'Canada', 310, 8800, 8.4], ['AUS', 'Australia', 240, 7100, 9.0],
    ['DEU', 'Germany', 196, 6900, 10.3], ['IND', 'India', 170, 11800, 14.7], ['FRA', 'France', 122, 4200, 11.0], ['NLD', 'Netherlands', 94, 2600, 9.8],
    ['IRL', 'Ireland', 71, 1900, 7.9], ['ZAF', 'South Africa', 54, 2300, 12.2]] as [$iso, $name, $c, $i, $p]) {
    $countries[] = $row($name, $c, $i, $p, ['code' => $iso]);
}

$devices = [$row('Mobile', 2290, 71500, 9.9), $row('Desktop', 1310, 36200, 7.2), $row('Tablet', 112, 4900, 10.8)];
$appearance = [$row('Web light', 3305, 98000, 8.6), $row('Product snippets', 240, 6200, 6.1), $row('Merchant listings', 118, 4400, 5.7), $row('Videos', 36, 2800, 9.4), $row('FAQ rich results', 13, 900, 7.8)];

// ---- Daily series (Google Analytics 4, organic search only) -------------------------------------------------------------
$ga = [];
foreach ($daily as $d) {
    $sessions = (int) round($d['clicks'] * (0.86 + $pick(-6, 6) / 100));
    $ga[] = ['date' => $d['date'], 'sessions' => $sessions, 'users' => (int) round($sessions * 0.82), 'engaged' => (int) round($sessions * (0.61 + $pick(-4, 4) / 100)), 'conversions' => (int) round($sessions * 0.021)];
}
$gaRow = fn (string $label, int $sessions, float $engagement, int $conv, array $extra = []) => ['label' => $label, 'sessions' => $sessions, 'users' => (int) round($sessions * 0.8),
    'engagement_rate' => $engagement, 'conversions' => $conv, 'prev_sessions' => max(1, (int) round($sessions / (1 + $pick(-15, 25) / 100)))] + $extra;

$analytics = [
    'daily' => $ga,
    'landing_pages' => [$gaRow('/', 640, 0.66, 18), $gaRow('/running-shoes/', 590, 0.71, 31), $gaRow('/blog/how-to-choose-running-shoes/', 455, 0.58, 6),
        $gaRow('/trail-running/best-trail-shoes-2026/', 402, 0.63, 14), $gaRow('/hiking/waterproof-boots/', 281, 0.69, 12), $gaRow('/blog/marathon-training-plan/', 240, 0.52, 3),
        $gaRow('/running-shoes/flat-feet/', 166, 0.74, 11), $gaRow('/sale/women-running/', 88, 0.6, 5), $gaRow('/returns/', 150, 0.8, 0)],
    'sources' => [$gaRow('google / organic', 3050, 0.65, 71), $gaRow('bing / organic', 190, 0.6, 3), $gaRow('duckduckgo / organic', 64, 0.62, 1), $gaRow('ecosia.org / organic', 22, 0.58, 0)],
    'channels' => [['label' => 'Organic Search', 'sessions' => 3326], ['label' => 'Direct', 'sessions' => 1902], ['label' => 'Referral', 'sessions' => 611], ['label' => 'Organic Social', 'sessions' => 288], ['label' => 'Email', 'sessions' => 174]],
];

// ---- Connection ----------------------------------------------------------------------------------------------------------
$last = Carbon::now()->subHours(5);

return [
    'project' => ['name' => 'Example Shop', 'domain' => 'example-shop.com', 'verified' => true],
    'meta' => ['today' => Carbon::today()->toDateString(), 'latest_date' => $end->toDateString(), 'timezone_note' => 'Search Console dates are Pacific Time.'],
    'connection' => [
        'account' => 'owner@example-shop.com',
        'connected_at' => Carbon::now()->subDays(23)->toDateString(),
        'scopes' => ['webmasters.readonly', 'analytics.readonly'],
        'gsc_property' => 'sc-domain:example-shop.com',
        'ga_property' => ['id' => 'properties/318204455', 'name' => 'Example Shop — GA4'],
        'last_sync' => $last->toDateTimeString(),
        'rows' => ['search' => 184320, 'analytics' => 9760],
        'revoked_error' => 'Google no longer accepts the saved sign-in (invalid_grant). Syncing has stopped.',
    ],
    'properties' => [
        'gsc' => [
            ['id' => 'sc-domain:example-shop.com', 'type' => 'Domain', 'level' => 'siteOwner'],
            ['id' => 'https://www.example-shop.com/', 'type' => 'URL prefix', 'level' => 'siteFullUser'],
            ['id' => 'https://blog.example-shop.com/', 'type' => 'URL prefix', 'level' => 'siteRestrictedUser'],
            ['id' => 'https://other-brand.net/', 'type' => 'URL prefix', 'level' => 'siteOwner'],
            ['id' => 'sc-domain:old-shop.org', 'type' => 'Domain', 'level' => 'siteUnverifiedUser'],
        ],
        'ga4' => [
            ['id' => 'properties/318204455', 'name' => 'Example Shop — GA4', 'account' => 'Example Shop'],
            ['id' => 'properties/402991007', 'name' => 'Example Shop — Staging', 'account' => 'Example Shop'],
            ['id' => 'properties/118830022', 'name' => 'Other Brand — GA4', 'account' => 'Other Brand Ltd'],
        ],
    ],
    'sync_runs' => [
        ['range' => Carbon::now()->subDays(5)->toDateString().' → '.$end->toDateString(), 'rows' => 6840, 'duration' => '42 s', 'status' => 'success', 'started' => Carbon::now()->subHours(5)->toDateTimeString(), 'error' => null],
        ['range' => Carbon::now()->subDays(6)->toDateString().' → '.Carbon::now()->subDays(3)->toDateString(), 'rows' => 6512, 'duration' => '39 s', 'status' => 'success', 'started' => Carbon::now()->subHours(29)->toDateTimeString(), 'error' => null],
        ['range' => Carbon::now()->subDays(7)->toDateString().' → '.Carbon::now()->subDays(4)->toDateString(), 'rows' => 3120, 'duration' => '1 m 12 s', 'status' => 'partial', 'started' => Carbon::now()->subHours(53)->toDateTimeString(), 'error' => 'Quota exceeded for one 7-day chunk; it resumes on the next run.'],
        ['range' => Carbon::now()->subDays(90)->toDateString().' → '.Carbon::now()->subDays(8)->toDateString(), 'rows' => 167848, 'duration' => '9 m 03 s', 'status' => 'success', 'started' => Carbon::now()->subDays(23)->toDateTimeString(), 'error' => null],
    ],
    'search' => ['daily' => $daily, 'queries' => $queries, 'pages' => $pageRows, 'countries' => $countries, 'devices' => $devices, 'appearance' => $appearance],
    'analytics' => $analytics,
    // M5.9: pages with impressions but a crawl problem (orphan / not indexable / not crawled).
    'crawl_join' => [
        ['url' => 'https://example-shop.com/old-landing/spring-campaign/', 'impressions' => 3900, 'problem' => 'Not indexable (noindex)', 'tone' => 'danger'],
        ['url' => 'https://example-shop.com/outlet/clearance/', 'impressions' => 2800, 'problem' => 'Orphan page (no internal links)', 'tone' => 'warning'],
        ['url' => 'https://example-shop.com/blog/shoe-size-chart/', 'impressions' => 3100, 'problem' => 'Orphan page (no internal links)', 'tone' => 'warning'],
        ['url' => 'https://example-shop.com/tag/shoes/', 'impressions' => 1900, 'problem' => 'Duplicate content', 'tone' => 'warning'],
    ],
    // M5.9: sample for the page-detail panel.
    'page_detail' => [
        'url' => 'https://example-shop.com/running-shoes/flat-feet/', 'clicks' => 176, 'impressions' => 3900, 'ctr' => 0.0451, 'position' => 4.8,
        'queries' => [['label' => 'running shoes for flat feet', 'clicks' => 92, 'impressions' => 1400, 'position' => 3.1], ['label' => 'best shoes for flat feet', 'clicks' => 40, 'impressions' => 1100, 'position' => 5.0],
            ['label' => 'flat feet running', 'clicks' => 22, 'impressions' => 700, 'position' => 6.4], ['label' => 'arch support running shoes', 'clicks' => 14, 'impressions' => 480, 'position' => 7.7]],
    ],
];
