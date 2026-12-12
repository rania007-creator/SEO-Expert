<?php

/*
 * MODULE 7 — STATIC FRONTEND SAMPLE DATA (not real: no competitor was crawled, no SEO-tool provider was asked, nothing was analysed).
 *
 * Returns the `$cp` array that every view in resources/views/competitors reads. When the Module 7 backend exists, the controller passes
 * the same shape as `$cp` and the single `$cp ??= require ...` line in index.blade.php is deleted. The shape is documented in
 * docs/MODULE7_FRONTEND.md. Everything is deterministic. Volume and difficulty stand in for what an optional keyword-data provider
 * would return; the UI hides them unless the preview switch says a provider is connected.
 */

use Illuminate\Support\Carbon;

$today = Carbon::today();
$ago = fn (int $d) => $today->copy()->subDays($d)->toDateString();
$slug = fn (string $t) => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($t)), '-');

$clusters = [
    ['key' => 'trail', 'name' => 'Trail running', 'pillar' => 'The complete guide to trail running', 'terms' => ['trail shoes', 'grip', 'gore-tex', 'poles', 'gear']],
    ['key' => 'hiking', 'name' => 'Hiking gear', 'pillar' => 'Hiking gear: what to buy and what to skip', 'terms' => ['boots', 'backpacks', 'waterproof', 'layering']],
    ['key' => 'training', 'name' => 'Running training', 'pillar' => 'Running training plans for every level', 'terms' => ['marathon', '5k', 'intervals', 'pace']],
    ['key' => 'recovery', 'name' => 'Injury and recovery', 'pillar' => 'Running injuries: causes, prevention and recovery', 'terms' => ['shin splints', 'plantar fasciitis', 'stretching']],
    ['key' => 'care', 'name' => 'Shoe care', 'pillar' => 'How to clean, dry and extend the life of running shoes', 'terms' => ['cleaning', 'insoles', 'lacing']],
];

$pageTitles = [
    1 => ['Trail shoe grip explained', 'Best waterproof trail shoes', 'Trail running for beginners', 'How to choose trail poles', 'Ultra marathon packing list', 'Trail vs road shoes: the real differences', 'Night running gear checklist', 'Hydration vests compared'],
    2 => ['Marathon training plan: 16 weeks', '5K to 10K plan', 'Interval workouts that work', 'Shin splints: causes and fixes', 'Plantar fasciitis and running', 'How to find your race pace', 'Stretching routine after a run'],
    3 => ['Waterproof hiking boots tested'],
    4 => ['Clean running shoes the right way', 'Insoles for flat feet', 'Lacing techniques for wide feet', 'How long do running shoes last'],
];
$topics = [
    1 => ['trail shoes', 'grip', 'gore-tex', 'poles', 'ultra', 'hydration', 'night running'],
    2 => ['marathon', '5k', 'intervals', 'pace', 'shin splints', 'plantar fasciitis', 'stretching'],
    3 => ['waterproof', 'boots', 'hiking'],
    4 => ['cleaning', 'insoles', 'lacing', 'shoe lifespan'],
];

mt_srand(707);
$pages = [];
foreach ($pageTitles as $cid => $titles) {
    foreach ($titles as $i => $t) {
        $pages[$cid][] = [
            'url' => '/'.$slug($t),
            'title' => $t,
            'words' => mt_rand(700, 3200),
            'schema' => ['Article', 'FAQPage', 'Product', 'HowTo'][($i + $cid) % 4],
            'topics' => array_slice($topics[$cid], $i % 3, 2),
            'links' => mt_rand(6, 48),
        ];
    }
}

$competitors = [
    ['id' => 1, 'name' => 'TrailForge', 'domain' => 'trailforge.com', 'source' => 'manual', 'status' => 'active', 'crawl' => 'completed', 'last_crawled' => $ago(3), 'pages_found' => 48, 'keywords_found' => 1240, 'shared_keywords' => 286, 'avg_position' => 9.4, 'note' => null, 'topics' => $topics[1], 'pages' => $pages[1]],
    ['id' => 2, 'name' => "Runner's Den", 'domain' => 'runnersden.co', 'source' => 'manual', 'status' => 'active', 'crawl' => 'completed', 'last_crawled' => $ago(5), 'pages_found' => 50, 'keywords_found' => 1630, 'shared_keywords' => 341, 'avg_position' => 7.8, 'note' => 'Crawl stopped at the 50-page limit.', 'topics' => $topics[2], 'pages' => $pages[2]],
    ['id' => 3, 'name' => 'Outdoor Peak', 'domain' => 'outdoorpeak.com', 'source' => 'suggested', 'status' => 'active', 'crawl' => 'completed', 'last_crawled' => $ago(3), 'pages_found' => 1, 'keywords_found' => 210, 'shared_keywords' => 64, 'avg_position' => 14.6, 'note' => 'Only one public page was found (the rest sit behind a login or are disallowed).', 'topics' => $topics[3], 'pages' => $pages[3]],
    ['id' => 4, 'name' => 'StrideLab', 'domain' => 'stridelab.io', 'source' => 'manual', 'status' => 'disabled', 'crawl' => 'blocked', 'last_crawled' => $ago(21), 'pages_found' => 4, 'keywords_found' => 480, 'shared_keywords' => 97, 'avg_position' => 11.2, 'note' => "robots.txt disallows our crawler on most of this site, so only 4 pages were read. We obey it and don't retry.", 'topics' => $topics[4], 'pages' => $pages[4]],
];

$suggestions = [
    ['id' => 101, 'name' => 'PeakMile', 'domain' => 'peakmile.com', 'shared_keywords' => 212, 'overlap' => 38],
    ['id' => 102, 'name' => 'Hike Haven', 'domain' => 'hikehaven.net', 'shared_keywords' => 158, 'overlap' => 27],
    ['id' => 103, 'name' => 'Sole Works', 'domain' => 'soleworks.co', 'shared_keywords' => 133, 'overlap' => 22],
];

// [keyword, intent, volume, difficulty, cluster, our position (null = no ranking), [competitor id => position]]
$kseed = [
    ['best trail running shoes for wide feet', 'commercial', 2900, 41, 'trail', null, [1 => 3, 2 => 8]],
    ['trail running shoe grip lugs', 'informational', 1600, 28, 'trail', null, [1 => 2]],
    ['ultra marathon packing list', 'informational', 3600, 35, 'trail', 74, [1 => 4, 2 => 11]],
    ['best hydration vest for running', 'commercial', 8100, 55, 'trail', null, [1 => 5, 2 => 9, 3 => 18]],
    ['trail running poles worth it', 'informational', 1900, 30, 'trail', 58, [1 => 6]],
    ['waterproof hiking boots women', 'transactional', 9900, 62, 'hiking', 52, [3 => 3, 1 => 12]],
    ['best lightweight hiking backpack', 'commercial', 6600, 57, 'hiking', null, [3 => 7, 4 => 15]],
    ['how to layer for winter hiking', 'informational', 4400, 33, 'hiking', null, [3 => 5]],
    ['marathon training plan 16 weeks', 'informational', 12100, 49, 'training', 61, [2 => 2, 1 => 14, 4 => 9]],
    ['5k to 10k training plan', 'informational', 8100, 37, 'training', null, [2 => 3]],
    ['interval workouts for beginners', 'informational', 5400, 31, 'training', null, [2 => 4, 4 => 10]],
    ['how to find your race pace', 'informational', 3300, 26, 'training', 88, [2 => 5]],
    ['half marathon pace chart', 'informational', 14800, 44, 'training', null, [2 => 1, 1 => 13]],
    ['shin splints running treatment', 'informational', 18100, 52, 'recovery', null, [2 => 6, 4 => 12]],
    ['plantar fasciitis running shoes', 'commercial', 9900, 58, 'recovery', 64, [2 => 8, 4 => 4]],
    ['stretching routine after running', 'informational', 6600, 29, 'recovery', null, [2 => 3, 1 => 7]],
    ['how to clean running shoes', 'informational', 8100, 22, 'care', null, [4 => 2, 1 => 10]],
    ['best insoles for flat feet runners', 'commercial', 5400, 46, 'care', 55, [4 => 5]],
    ['lacing techniques for wide feet', 'informational', 2900, 19, 'care', null, [4 => 1]],
    ['how long do running shoes last', 'informational', 14800, 36, 'care', 53, [4 => 6, 2 => 17]],
    ['trail vs road running shoes', 'informational', 3600, 33, 'trail', 71, [1 => 3, 2 => 12]],
    ['carbon plate shoes for trail', 'commercial', 2200, 47, 'trail', null, [1 => 9]],
    ['night running safety gear', 'informational', 2400, 24, 'trail', null, [1 => 4, 3 => 20]],
    ['best running watch for marathon', 'commercial', 12100, 68, 'training', null, [2 => 14, 1 => 19, 3 => 22]],
];
$keywordGaps = [];
foreach ($kseed as $i => [$kw, $intent, $vol, $diff, $cl, $ours, $c]) {
    $cov = count($c);
    $best = min($c);
    $score = (int) min(98, round((18 * $cov + 9 * log10($vol) + (100 - $diff) * 0.22 + max(0, 30 - $best) * 0.5 + ($ours === null ? 6 : 0)) * 0.72));
    $keywordGaps[] = ['id' => $i + 1, 'keyword' => $kw, 'intent' => $intent, 'volume' => $vol, 'difficulty' => $diff, 'cluster' => $cl, 'our_position' => $ours,
        'competitors' => array_map(fn ($id, $p) => ['id' => $id, 'position' => $p], array_keys($c), array_values($c)), 'score' => $score,
        'status' => in_array($i, [4, 12], true) ? 'planned' : ($i === 20 ? 'dismissed' : 'open')];
}

// [topic, intent, cluster, competitor ids, related competitor pages, content type, action, similarity (0-1), our closest page, suggested title, missing subtopics, score]
$cseed = [
    ['Trail shoe grip and lug design', 'informational', 'trail', [1, 2], 5, 'guide', 'create_new', 0.12, null, 'Trail Shoe Grip Explained: Lugs, Rubber and Terrain', ['Lug depth by terrain', 'Rubber compounds', 'Wet rock traction'], 84],
    ['Ultra marathon packing list', 'informational', 'trail', [1], 4, 'blog_post', 'create_new', 0.18, null, 'Ultra Marathon Packing List: What to Carry and What to Leave', ['Mandatory kit', 'Food and hydration', 'Drop bag planning'], 71],
    ['Hydration vests compared', 'commercial', 'trail', [1, 2, 3], 3, 'comparison', 'create_new', 0.21, null, 'Best Running Hydration Vests Compared (Tested)', ['Capacity vs fit', 'Soft flask vs bladder', 'Price tiers'], 82],
    ['Marathon training plans', 'informational', 'training', [2, 1], 6, 'guide', 'improve_existing', 0.52, '/blog/marathon-training-plan', 'Marathon Training Plan: 16 Weeks, Four Levels', ['Plan by level', 'Taper weeks', 'Long run progression'], 78],
    ['Interval workouts', 'informational', 'training', [2], 4, 'blog_post', 'create_new', 0.14, null, 'Interval Workouts for Runners: Sessions That Actually Work', ['Track vs trail intervals', 'Recovery length', 'Weekly structure'], 66],
    ['Shin splints causes and recovery', 'informational', 'recovery', [2, 4], 5, 'guide', 'create_new', 0.09, null, 'Shin Splints: Causes, Treatment and Return to Running', ['Footwear link', 'Rehab exercises', 'When to see a doctor'], 80],
    ['Plantar fasciitis and running', 'informational', 'recovery', [2, 4], 3, 'faq', 'expand_subtopics', 0.44, '/guides/running-shoes-flat-feet', 'Plantar Fasciitis and Running: Your Questions Answered', ['Stretch routines', 'Night splints', 'Shoe features that help'], 62],
    ['Stretching after a run', 'informational', 'recovery', [2, 1], 3, 'blog_post', 'supporting', 0.17, null, 'A 10-Minute Stretching Routine After Every Run', ['Calf and hip sequence', 'Foam rolling'], 48],
    ['How to clean running shoes', 'informational', 'care', [4, 1], 3, 'blog_post', 'create_new', 0.11, null, 'How to Clean Running Shoes Without Ruining Them', ['Machine washing myths', 'Drying safely', 'Odour removal'], 58],
    ['Insoles for flat feet', 'commercial', 'care', [4], 2, 'category_page', 'improve_existing', 0.47, '/category/insoles', 'Insoles for Flat Feet: Support Levels Compared', ['Arch height guide', 'Trim-to-fit tips'], 54],
    ['Waterproof hiking boots testing', 'commercial', 'hiking', [3], 2, 'comparison', 'refresh', 0.61, '/category/hiking-boots', 'Waterproof Hiking Boots Tested: 2026 Update', ['Membrane durability', 'Break-in time', 'Winter use'], 57],
    ['Layering for winter hiking', 'informational', 'hiking', [3], 1, 'guide', 'create_new', 0.1, null, 'Winter Hiking Layering System: Base, Mid, Shell', ['Fabric choices', 'Venting while climbing'], 45],
    ['Lacing for wide feet', 'informational', 'care', [4], 1, 'faq', 'supporting', 0.29, '/blog/how-to-lace-running-shoes', 'Lacing Techniques for Wide Feet', ['Window lacing', 'Heel lock'], 36],
    ['Night running gear', 'informational', 'trail', [1, 3], 2, 'blog_post', 'create_new', 0.16, null, 'Night Running Gear Checklist: Be Seen, Stay Safe', ['Headlamp lumens', 'Reflective kit'], 52],
    ['5K to 10K progression', 'informational', 'training', [2], 2, 'guide', 'create_new', 0.13, null, 'From 5K to 10K: A 6-Week Plan', ['Weekly mileage', 'Pacing'], 49],
    ['Running shoe lifespan', 'informational', 'care', [4, 2], 2, 'blog_post', 'refresh', 0.66, '/blog/how-long-running-shoes-last', 'How Long Do Running Shoes Last? Updated Mileage Guide', ['Wear signs', 'Rotation'], 41],
];
$contentGaps = [];
foreach ($cseed as $i => [$topic, $intent, $cl, $cids, $rel, $type, $action, $sim, $page, $title, $subs, $score]) {
    $contentGaps[] = ['id' => $i + 1, 'topic' => $topic, 'intent' => $intent, 'cluster' => $cl, 'competitors' => $cids, 'related_pages' => $rel, 'content_type' => $type, 'action' => $action,
        'similarity' => $sim, 'our_page' => $page, 'title' => $title, 'slug' => '/'.$slug($title), 'missing' => $subs, 'score' => $score,
        'status' => $i === 3 ? 'planned' : ($i === 12 ? 'dismissed' : 'open')];
}

return [
    'meta' => ['plan_limit' => 5, 'gap_similarity_threshold' => 0.35, 'our_pages' => 62, 'our_ranking_keywords' => 412, 'our_avg_position' => 12.1, 'generated' => $ago(1)],
    'project' => ['domain' => 'example-shop.com'],
    'intents' => ['informational' => 'Informational', 'commercial' => 'Commercial', 'transactional' => 'Transactional', 'navigational' => 'Navigational'],
    'content_types' => ['blog_post' => 'Blog post', 'landing_page' => 'Landing page', 'comparison' => 'Comparison', 'guide' => 'Guide', 'faq' => 'FAQ', 'category_page' => 'Category page'],
    'actions' => ['create_new' => 'Create new article', 'improve_existing' => 'Improve existing page', 'expand_subtopics' => 'Expand missing subtopics', 'refresh' => 'Refresh outdated content', 'supporting' => 'Supporting content'],
    'clusters' => $clusters,
    'competitors' => $competitors,
    'suggestions' => $suggestions,
    'keyword_gaps' => $keywordGaps,
    'content_gaps' => $contentGaps,
];
