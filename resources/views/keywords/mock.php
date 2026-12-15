<?php

/*
 * MODULE 6 — STATIC FRONTEND SAMPLE DATA (not real, not from Google, not from any SEO-tool provider).
 *
 * Returns the `$kw` array that every view in resources/views/keywords reads. When the Module 6 backend exists, the controller passes the
 * same shape as `$kw` and the single `$kw ??= require ...` line in index.blade.php is deleted. The shape is documented in
 * docs/MODULE6_FRONTEND.md. Everything is deterministic (seeded) so reloads look the same. Volume and difficulty stand in for what an
 * optional SEO-tool provider would return; the UI hides them unless the preview switch says a provider is connected.
 */

use Illuminate\Support\Carbon;

mt_srand(606);

$latest = Carbon::today()->subDays(2)->toDateString();   // Search Console data lags about two days
$days = 90;
$rnd = fn (int $lo, int $hi) => mt_rand($lo, $hi);
$domain = 'example-shop.com';

// [query, intent, volume, difficulty, position, 28d clicks, 28d impressions, trend drift %, path, tags]
$seed = [
    ['running shoes for flat feet', 'commercial', 5400, 38, 4.2, 412, 6100, 12, '/guides/running-shoes-flat-feet', ['guide']],
    ['best trail running shoes 2026', 'commercial', 12100, 61, 6.8, 365, 9800, 22, '/blog/best-trail-running-shoes', ['trail', 'blog']],
    ['example shop discount code', 'navigational', 880, 8, 1.3, 340, 1900, 2, '/offers', ['brand']],
    ['how to choose running shoes', 'informational', 9900, 44, 7.9, 288, 7400, -6, '/guides/choose-running-shoes', ['guide']],
    ['waterproof hiking boots', 'commercial', 14800, 66, 9.4, 251, 8800, 31, '/category/hiking-boots', ['hiking']],
    ['buy running shoes online', 'transactional', 8100, 58, 5.1, 233, 5200, -4, '/category/running-shoes', ['running']],
    ['marathon training plan beginners', 'informational', 22200, 52, 11.6, 214, 12100, 9, '/blog/marathon-training-plan', ['blog']],
    ['cushioned running shoes', 'commercial', 4400, 41, 6.2, 198, 4700, -24, '/category/cushioned-shoes', ['running']],
    ['example shop returns policy', 'navigational', 320, 4, 1.1, 176, 820, 0, '/returns', ['brand']],
    ['trail vs road running shoes', 'informational', 3600, 33, 8.7, 161, 6600, 18, '/blog/trail-vs-road', ['trail', 'blog']],
    ['running socks merino', 'commercial', 2900, 29, 5.8, 149, 3900, 5, '/category/running-socks', ['running']],
    ['lightweight hiking backpack', 'commercial', 6600, 47, 12.4, 137, 7100, 27, '/category/backpacks', ['hiking']],
    ['how long do running shoes last', 'informational', 14800, 36, 8.1, 126, 9300, -18, '/blog/how-long-running-shoes-last', ['blog']],
    ['carbon plate running shoes', 'commercial', 9900, 63, 10.2, 118, 5400, 35, '/blog/carbon-plate-shoes', ['running', 'blog']],
    ['zero drop shoes', 'commercial', 5400, 40, 13.5, 109, 6100, 4, '/category/zero-drop', ['running']],
    ['örtliche laufschuhe kaufen', 'transactional', 720, 21, 6.9, 96, 1500, 7, '/de/laufschuhe', ['de']],
    ['best running shoes 👟', 'commercial', 18100, 72, 7.3, 88, 2100, -3, '/blog/best-running-shoes', ['running', 'blog']],
    ['trail running gear checklist', 'informational', 2400, 27, 9.9, 83, 4300, 14, '/blog/trail-gear-checklist', ['trail', 'blog']],
    ['running shoe size guide', 'informational', 3300, 30, 6.4, 77, 3300, -22, '/guides/shoe-size', ['guide']],
    ['example shop reviews', 'navigational', 260, 5, 2.2, 72, 640, 1, '/reviews', ['brand']],
    ['stability running shoes', 'commercial', 6600, 49, 11.1, 66, 4100, 8, '/category/stability-shoes', ['running']],
    ['women’s running shoes sale', 'transactional', 4800, 51, 14.2, 61, 5800, -15, '/sale/women-running', ['running', 'sale']],
    ['how to lace running shoes', 'informational', 18100, 25, 15.8, 54, 7600, 38, '/blog/how-to-lace-running-shoes', ['blog']],
    ['gore-tex trail shoes', 'commercial', 2900, 45, 12.0, 49, 2900, 11, '/category/gore-tex', ['trail']],
    ['kids running shoes', 'transactional', 3600, 42, 17.4, 41, 3700, 3, '/category/kids', ['running']],
    ['running shoes vs walking shoes', 'informational', 2400, 28, 18.9, 36, 4900, 29, '/blog/running-vs-walking-shoes', ['blog']],
    ['best socks for blisters', 'commercial', 1900, 24, 9.1, 33, 2600, -28, '/blog/socks-for-blisters', ['blog']],
    ['trail running poles', 'commercial', 2200, 39, 13.0, 29, 3100, 19, '/category/poles', ['trail']],
    ['half marathon pace calculator', 'informational', 27100, 55, 19.6, 24, 6200, 6, '/tools/pace-calculator', ['tools']],
    ['buy hiking socks', 'transactional', 1600, 31, 7.7, 22, 1400, -2, '/category/hiking-socks', ['hiking']],
    ['running belt for phone', 'commercial', 3600, 35, 5.5, 21, 1100, 0, '/category/running-accessories', ['running']],
    ['example shop gift card', 'navigational', 210, 3, 1.6, 19, 150, 0, '/gift-cards', ['brand']],
    ['shoe insoles for plantar fasciitis', 'commercial', 8100, 53, 16.3, 17, 3900, -9, '/category/insoles', ['guide']],
    ['trail shoes grip lugs explained', 'informational', 590, 16, 8.4, 15, 520, 41, '/blog/trail-shoe-lugs', ['trail', 'blog']],
    ['minimalist running shoes', 'commercial', 4400, 37, 10.9, 13, 2300, -12, '/category/minimalist', ['running']],
    ['where to buy trail running shoes', 'transactional', 1300, 26, 14.8, 11, 1700, 16, '/category/trail-shoes', ['trail']],
    ['pronation test at home', 'informational', 1900, 22, 12.7, 9, 1250, 24, '/guides/pronation-test', ['guide']],
];

$intentLabels = ['informational' => 'Informational', 'commercial' => 'Commercial', 'transactional' => 'Transactional', 'navigational' => 'Navigational'];
$keywords = [];

foreach ($seed as $n => [$q, $intent, $vol, $diff, $pos, $clicks, $impr, $drift, $path, $tags]) {
    $url = "https://$domain$path";
    $positions = [];
    $clickSeries = [];
    for ($d = 0; $d < $days; $d++) {
        $t = $d / ($days - 1);                                  // 0 = oldest, 1 = latest
        $start = $pos + (-$drift / 100) * 6;                    // rising keyword improves (lower number) over the period
        $p = $start + ($pos - $start) * $t + $rnd(-35, 35) / 100;
        $positions[] = round(max(1.0, $p), 1);
        $base = $clicks / 28 * (0.8 + 0.2 * $t + ($drift / 100) * $t);
        $clickSeries[] = max(0, (int) round($base + $rnd(-100, 100) / 100 * max(1, $base * 0.35)));
    }
    $prevClicks = max(1, (int) round($clicks / (1 + $drift / 100)));
    $prevImpr = max(1, (int) round($impr / (1 + ($drift + $rnd(-8, 8)) / 100)));
    $prevPos = round(max(1.0, $pos + (-$drift / 100) * 6 * 0.5 + $rnd(-4, 4) / 10), 1);

    $urls = [['url' => $url, 'position' => $pos, 'clicks' => $clicks, 'impressions' => $impr]];
    if (in_array($n, [3, 7, 16, 18, 25], true)) {              // cannibalization samples: a second URL also ranks for the query
        $second = "https://$domain/blog/".preg_replace('/[^a-z0-9]+/', '-', strtolower(implode(' ', array_slice(explode(' ', $q), 0, 2)))).'-tips';
        $urls[0]['clicks'] = (int) round($clicks * 0.55);
        $urls[0]['impressions'] = (int) round($impr * 0.52);
        $urls[] = ['url' => $second, 'position' => round($pos + $rnd(8, 25) / 10, 1), 'clicks' => (int) round($clicks * 0.45), 'impressions' => (int) round($impr * 0.48)];
    }

    $keywords[] = [
        'id' => $n + 1, 'query' => $q, 'intent' => $intent, 'intent_manual' => false,
        'volume' => $vol, 'difficulty' => $diff,                // provider figures: shown only when the preview says a provider is connected
        'position' => $pos, 'prev_position' => $prevPos, 'clicks' => $clicks, 'impressions' => $impr,
        'prev_clicks' => $prevClicks, 'prev_impressions' => $prevImpr,
        'url' => $url, 'urls' => $urls, 'tracked' => $n % 5 !== 4, 'tags' => $tags, 'source' => $n === 33 || $n === 34 ? 'manual' : ($n === 35 ? 'import' : 'gsc'),
        'positions' => $positions, 'clicks_daily' => $clickSeries,
        'related' => array_values(array_filter([$seed[($n + 1) % count($seed)][0], $seed[($n + 7) % count($seed)][0], $seed[($n + 13) % count($seed)][0]], fn ($r) => $r !== $q)),
    ];
}

// ---- Opportunities, derived with the thresholds from spec M6.4 (documented in docs/MODULE6_FRONTEND.md) -------------------------
$cfg = ['quick_win_min' => 4.0, 'quick_win_max' => 15.0, 'min_impressions' => 4500, 'low_ctr_ratio' => 0.6, 'decline_pct' => 15, 'rise_pct' => 25, 'cannibal_min_impressions' => 400];
$benchmark = fn (float $p) => match (true) {
    $p <= 1.5 => 0.28, $p <= 2.5 => 0.15, $p <= 3.5 => 0.10, $p <= 5.5 => 0.06, $p <= 8.5 => 0.035, $p <= 12 => 0.02, $p <= 20 => 0.01, default => 0.004
};
$priority = fn (float $s) => $s >= 70 ? 'high' : ($s >= 40 ? 'medium' : 'low');
$opps = [];
$add = function (string $type, array $k, float $gain, float $confidence, float $ease, string $evidence, string $action, array $extra = []) use (&$opps, $priority) {
    $impact = min(100.0, $gain * 1.1);
    $score = round(min(100.0, $impact * $confidence * (0.5 + $ease / 2) * 1.6), 0);
    $opps[] = ['id' => count($opps) + 1, 'type' => $type, 'keyword_id' => $k['id'], 'query' => $k['query'], 'url' => $k['url'], 'gain' => (int) round($gain), 'score' => (int) $score,
        'priority' => $priority($score), 'evidence' => $evidence, 'action' => $action] + $extra;
};

foreach ($keywords as $k) {
    $ctr = $k['clicks'] / max(1, $k['impressions']);
    $dClicks = ($k['clicks'] - $k['prev_clicks']) / max(1, $k['prev_clicks']) * 100;
    $dImpr = ($k['impressions'] - $k['prev_impressions']) / max(1, $k['prev_impressions']) * 100;
    $bench = $benchmark($k['position']);

    if ($k['position'] >= $cfg['quick_win_min'] && $k['position'] <= $cfg['quick_win_max'] && $k['impressions'] >= $cfg['min_impressions']) {
        $target = $benchmark(3.0);
        $gain = max(0, $k['impressions'] * $target - $k['clicks']);
        $add('quick_win', $k, $gain, 0.8, max(0.2, (15 - $k['position']) / 11), sprintf('Average position %.1f with %s impressions in 28 days. Moving to position 3 would lift CTR from %.1f%% to about %.1f%%.', $k['position'], number_format($k['impressions']), $ctr * 100, $target * 100), 'Strengthen the page: expand the answer, add internal links, refresh the title.');
    }
    if ($k['impressions'] >= 500 && $k['position'] <= 12 && $ctr < $bench * $cfg['low_ctr_ratio']) {
        $gain = $k['impressions'] * $bench - $k['clicks'];
        $add('low_ctr', $k, $gain, 0.75, 0.9, sprintf('CTR %.1f%% is below %d%% of the %.1f%% benchmark for position %.1f (%s impressions).', $ctr * 100, $cfg['low_ctr_ratio'] * 100, $bench * 100, $k['position'], number_format($k['impressions'])), 'Rewrite the title tag and meta description to promise the answer.');
    }
    if ($dClicks <= -$cfg['decline_pct'] && $k['prev_clicks'] >= 30) {
        $add('declining', $k, $k['prev_clicks'] - $k['clicks'], 0.7, 0.6, sprintf('Clicks fell %.0f%% (%d to %d) and position moved from %.1f to %.1f against the previous 28 days.', abs($dClicks), $k['prev_clicks'], $k['clicks'], $k['prev_position'], $k['position']), 'Refresh the content and check for a new competitor or a technical change.', ['delta' => round($dClicks, 1)]);
    }
    if ($dImpr >= $cfg['rise_pct'] && $k['impressions'] >= 300) {
        $add('rising', $k, $k['impressions'] * 0.03, 0.6, 0.7, sprintf('Impressions grew %.0f%% (%s to %s). Demand is growing before clicks follow.', $dImpr, number_format($k['prev_impressions']), number_format($k['impressions'])), 'Support the trend with a dedicated section or a fresh internal-link push.', ['delta' => round($dImpr, 1)]);
    }
    if (count($k['urls']) >= 2 && min(array_column($k['urls'], 'impressions')) >= $cfg['cannibal_min_impressions'] && $k['urls'][0]['impressions'] / max(1, $k['impressions']) < 0.7) {
        $add('cannibalization', $k, $k['clicks'] * 0.25, 0.55, 0.5, sprintf('%d URLs rank for this query and neither dominates: %s (%d%% of impressions) and %s (%d%%). Potential cannibalization only.', count($k['urls']), str_replace("https://$domain", '', $k['urls'][0]['url']), round($k['urls'][0]['impressions'] / $k['impressions'] * 100), str_replace("https://$domain", '', $k['urls'][1]['url']), round($k['urls'][1]['impressions'] / $k['impressions'] * 100)), 'Pick one primary URL, merge or differentiate the other, and re-point internal links.', ['urls' => $k['urls']]);
    }
}
usort($opps, fn ($a, $b) => $b['score'] <=> $a['score']);
foreach ($opps as $i => &$o) {
    $o['id'] = $i + 1;
}
unset($o);

return [
    'project' => ['domain' => $domain],
    'meta' => ['latest_date' => $latest, 'days' => $days, 'window' => 28],
    'config' => $cfg,
    'intents' => $intentLabels,
    'keywords' => $keywords,
    'opportunities' => $opps,
    'connection' => ['gsc_connected' => true, 'property' => "sc-domain:$domain", 'last_sync' => Carbon::now()->subHours(5)->format('Y-m-d H:i')],
];
