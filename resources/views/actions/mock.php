<?php

/*
 * MODULE 9 — STATIC FRONTEND SAMPLE DATA (not real: no action was created, approved, scheduled or executed, no website was changed).
 *
 * Returns the `$ac` array that every view in resources/views/actions reads. When the Module 9 backend exists, the controller passes the
 * same shape as `$ac` and the single `$ac ??= require ...` line in index.blade.php is deleted. Shape: docs/MODULE9_FRONTEND.md.
 * Deterministic; uses the same fictional site as the Module 7 and 8 sample data.
 */

use Illuminate\Support\Carbon;

$now = Carbon::now()->startOfHour();
$ago = fn (int $h) => $now->copy()->subHours($h)->format('Y-m-d\TH:i');
$ahead = fn (int $h) => $now->copy()->addHours($h)->format('Y-m-d\TH:i');

$statuses = ['recommended' => 'Recommended', 'pending_approval' => 'Pending approval', 'approved' => 'Approved', 'scheduled' => 'Scheduled', 'executing' => 'Executing', 'completed' => 'Completed', 'failed' => 'Failed', 'rejected' => 'Rejected'];
$risks = ['low' => 'Low risk', 'medium' => 'Medium risk', 'high' => 'High risk'];
$priorities = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];
// The risk comes from this fixed map, never from the AI (FR-34).
$types = [
    'title_change' => ['label' => 'Change page title', 'risk' => 'low'],
    'meta_description' => ['label' => 'Write meta description', 'risk' => 'low'],
    'h1_change' => ['label' => 'Change main heading (H1)', 'risk' => 'low'],
    'image_alt' => ['label' => 'Add image alt text', 'risk' => 'low'],
    'internal_link_add' => ['label' => 'Add internal link', 'risk' => 'low'],
    'canonical_change' => ['label' => 'Change canonical URL', 'risk' => 'medium'],
    'schema_add' => ['label' => 'Add structured data', 'risk' => 'medium'],
    'redirect_add' => ['label' => 'Add redirect', 'risk' => 'high'],
    'noindex_change' => ['label' => 'Change indexing (noindex)', 'risk' => 'high'],
    'manual_task' => ['label' => 'Manual task', 'risk' => 'low'],
];
$members = [
    ['id' => 1, 'name' => 'Sara Khan', 'role' => 'owner'],
    ['id' => 2, 'name' => 'Omar Ali', 'role' => 'manager'],
    ['id' => 3, 'name' => 'Lena Park', 'role' => 'editor'],
    ['id' => 4, 'name' => 'Ravi Rao', 'role' => 'viewer'],
];

// [title, type, status, priority, page, element, assignee id|null, ai, current, proposed, reason, evidence[], age in hours, extras]
$seed = [
    ['Shorten the title of the trail shoes category page', 'title_change', 'pending_approval', 'high', '/products/trail-shoes', '<title>', 3, true,
        'Trail Running Shoes for Men and Women | Buy Online | Free Delivery | Example Shop Official Store', 'Trail Running Shoes for Men and Women | Example Shop',
        'The current title is 94 characters and is cut off in search results. The proposed title keeps the main keyword and the brand within 60 characters.',
        ['Audit rule TITLE_TOO_LONG (94 characters)', 'Search Console: 12,400 impressions, 2.1% click-through rate in the last 28 days'], 30, []],
    ['Write a meta description for the winter jackets page', 'meta_description', 'pending_approval', 'high', '/products/winter-jackets', '<meta name="description">', null, true,
        '', 'Shop warm, waterproof winter jackets for hiking and city wear. Free returns within 30 days and delivery in 2 to 4 days.',
        'The page has no meta description, so search engines pick a random snippet from the page.',
        ['Audit rule META_MISSING', 'Page has 3,900 impressions and 1.4% click-through rate'], 28, []],
    ['Redirect the old sale page to the new offers page', 'redirect_add', 'pending_approval', 'high', '/sale-2023', 'Redirect rule', 2, false,
        '/sale-2023 returns 404 (Not Found)', '301 Permanent redirect: /sale-2023  →  /offers',
        'The old sale page is still linked from 23 pages and has 14 external links. It returns 404, so the link value is lost.',
        ['Audit rule HTTP_4XX', '23 internal links and 14 backlinks point to this URL', 'Closest matching live page: /offers (similarity 0.82)'], 26, []],
    ['Add a link from the buying guide to the hiking boots page', 'internal_link_add', 'pending_approval', 'medium', '/blog/how-to-choose-boots', 'Paragraph 3', null, true,
        'Our guide explains how to pick the right fit and sole for rough ground.', 'Our guide explains how to pick the right fit and <a href="/products/hiking-boots">sole for rough ground</a>.',
        'The hiking boots page has only 1 internal link. The guide is on the same topic and already mentions the phrase.',
        ['Internal link suggestion (AI Assistant): relevance 91%', '/products/hiking-boots has 1 internal link'], 20, []],
    ['Add Product structured data to the trail shoes page', 'schema_add', 'recommended', 'medium', '/products/trail-shoes', '<script type="application/ld+json">', null, true,
        'No structured data found', '{"@type":"Product","name":"Trail Running Shoes","brand":"Example Shop","offers":{"@type":"AggregateOffer","priceCurrency":"USD"}}',
        'Product markup can show price and rating in search results. It still needs a manager to review the values.',
        ['Audit rule SCHEMA_MISSING', 'Competitor pages rank with rich results'], 18, []],
    ['Add alt text to the 6 hero images on the homepage', 'image_alt', 'approved', 'medium', '/', '<img> (6 images)', 3, true,
        'alt="" (empty) on 6 images', 'alt="Runner on a mountain trail at sunrise" (and 5 more, one per image)',
        'Empty alt text hurts accessibility and image search.', ['Audit rule IMG_ALT_MISSING (6 images)'], 52,
        ['approved_by' => 'Omar Ali', 'approved_at' => $ago(40)]],
    ['Change the H1 of the running socks page', 'h1_change', 'scheduled', 'low', '/products/running-socks', '<h1>', 2, true,
        'Socks', 'Running Socks for Trail and Road',
        'The H1 is a single generic word and does not contain the target keyword "running socks".',
        ['Audit rule H1_TOO_SHORT', 'Target keyword "running socks": position 14'], 70,
        ['approved_by' => 'Omar Ali', 'approved_at' => $ago(60), 'scheduled_at' => $ahead(30)]],
    ['Remove noindex from the new arrivals page', 'noindex_change', 'approved', 'high', '/new-arrivals', '<meta name="robots">', 2, false,
        '<meta name="robots" content="noindex, follow">', '<meta name="robots" content="index, follow">',
        'The page is set to noindex but listed in the sitemap and linked from the homepage. It looks unintentional.',
        ['Audit rule NOINDEX_UNEXPECTED', 'Listed in sitemap.xml', '41 internal links'], 80,
        ['approved_by' => 'Sara Khan', 'approved_at' => $ago(70), 'high_risk_confirmed_at' => $ago(70)]],
    ['Shorten the title of the about page', 'title_change', 'completed', 'low', '/about', '<title>', 3, true,
        'About Example Shop: Our Story, Our Team, Our Mission and Our Values', 'About Example Shop | Our Story and Team',
        'The title was 68 characters.', ['Audit rule TITLE_TOO_LONG'], 200,
        ['approved_by' => 'Omar Ali', 'approved_at' => $ago(190), 'completed_at' => $ago(180)]],
    ['Write a meta description for the contact page', 'meta_description', 'completed', 'low', '/contact', '<meta name="description">', 3, false,
        '', 'Contact Example Shop by phone, email or the form. Our support team replies within one business day.',
        'The page had no meta description (template advice).', ['Audit rule META_MISSING'], 230,
        ['approved_by' => 'Sara Khan', 'approved_at' => $ago(220), 'completed_at' => $ago(210)]],
    ['Change the title of the sneakers page', 'title_change', 'executing', 'medium', '/products/sneakers', '<title>', 2, true,
        'Sneakers', 'Sneakers for Everyday Wear | Example Shop',
        'The title is one word and does not match what people search for.', ['Audit rule TITLE_TOO_SHORT'], 100,
        ['approved_by' => 'Omar Ali', 'approved_at' => $ago(5)]],
    ['Add a link from the blog home to the size guide', 'internal_link_add', 'failed', 'low', '/blog', 'Sidebar block', 3, true,
        'Popular guides: Boots, Trail running', 'Popular guides: Boots, Trail running, <a href="/size-guide">Size guide</a>',
        'The size guide has only 2 internal links.', ['Internal link suggestion: relevance 84%'], 120,
        ['approved_by' => 'Omar Ali', 'approved_at' => $ago(30), 'error' => 'The page returned HTTP 503 when the change was applied. Nothing was changed.', 'attempts' => 1]],
    ['Redirect /shoes/old-trail to /products/trail-shoes', 'redirect_add', 'rejected', 'medium', '/shoes/old-trail', 'Redirect rule', null, false,
        '/shoes/old-trail returns 404', '301 Permanent redirect: /shoes/old-trail  →  /products/trail-shoes',
        'The old URL still has 6 backlinks.', ['Audit rule HTTP_4XX'], 150,
        ['rejected_by' => 'Sara Khan', 'reject_reason' => 'The old page is being relaunched next month. Do not redirect it.']],
    ['Write a new guide: trail running for beginners', 'manual_task', 'recommended', 'medium', '/blog (new page)', 'New page', 3, true,
        '', 'Plan and publish a 1,200-word guide that answers: gear, first route, pacing, safety.',
        'Competitors rank for "trail running for beginners" and this site has no page for it. A person must write it; it cannot be applied automatically.',
        ['Content gap: 9 related keywords, 4,800 searches per month'], 14, []],
    ['Set the canonical URL of the filtered boots page', 'canonical_change', 'recommended', 'medium', '/products/hiking-boots?color=brown', '<link rel="canonical">', null, false,
        'Canonical points to itself (with the colour filter)', 'Canonical points to /products/hiking-boots',
        'Filtered pages create near-duplicates of the main product page.', ['Audit rule DUPLICATE_URL_PARAMS'], 10, []],
    ['Add alt text to the product photos of the water bottle', 'image_alt', 'pending_approval', 'low', '/products/water-bottle', '<img> (3 images)', null, true,
        'alt="" (empty) on 3 images', 'alt="Steel water bottle, 750 ml, matte green" (and 2 more)',
        'Empty alt text hurts accessibility and image search.', ['Audit rule IMG_ALT_MISSING (3 images)'], 6, []],
];

$actions = [];
foreach ($seed as $i => [$title, $type, $status, $prio, $page, $element, $assignee, $ai, $current, $proposed, $reason, $evidence, $age, $extra]) {
    $id = $i + 1;
    $manual = $type === 'manual_task';
    // Status history: the path an action takes through the workflow (guide section 6.3). System rows come first.
    $path = ['detected', 'recommended'];
    if (! in_array($status, ['recommended'], true)) {
        $path[] = 'pending_approval';
    }
    $line = match ($status) {
        'approved' => ['approved'], 'scheduled' => ['approved', 'scheduled'], 'executing' => ['approved', 'executing'], 'completed' => ['approved', 'executing', 'completed'],
        'failed' => ['approved', 'executing', 'failed'], 'rejected' => ['rejected'], default => [],
    };
    $path = array_merge($path, $line);
    $history = [];
    foreach ($path as $step => $to) {
        $by = in_array($to, ['detected', 'recommended', 'pending_approval', 'executing', 'completed', 'failed'], true) ? 'System' : ($to === 'rejected' ? ($extra['rejected_by'] ?? 'Omar Ali') : ($extra['approved_by'] ?? 'Omar Ali'));
        $note = match (true) {
            $to === 'failed' => $extra['error'] ?? null,
            $to === 'rejected' => $extra['reject_reason'] ?? null,
            $to === 'approved' && ! $manual => 'Waiting for a website integration (Module 10).',
            default => null,
        };
        $history[] = ['status' => $to, 'by' => $by, 'at' => $now->copy()->subHours(max(0, $age - $step * 2))->format('Y-m-d\TH:i'), 'note' => $note];
    }
    $actions[] = array_merge([
        'id' => $id, 'title' => $title, 'type' => $type, 'status' => $status, 'priority' => $prio, 'risk' => $types[$type]['risk'], 'page' => $page, 'element' => $element,
        'assignee' => $assignee, 'ai' => $ai, 'manual' => $manual, 'current' => $current, 'proposed' => $proposed, 'reason' => $reason, 'evidence' => $evidence,
        'recommendation' => 'Recommendation #'.(100 + $id), 'created' => $ago($age), 'scheduled_at' => null, 'error' => null, 'attempts' => 0, 'max_attempts' => 3,
        'edited' => false, 'high_risk_confirmed_at' => null, 'history' => $history, 'comments' => [],
    ], $extra);
}
$actions[0]['comments'] = [['by' => 'Lena Park', 'at' => $ago(2), 'text' => 'The brand name must stay in the title. Checked: it does.']];
$actions[2]['comments'] = [['by' => 'Sara Khan', 'at' => $ago(20), 'text' => 'Please confirm that /offers is the final address before approving.']];

return [
    'meta' => ['approval_required' => true, 'max_schedule_days' => 90, 'max_attempts' => 3, 'integration' => false],
    'project' => ['domain' => 'example-shop.com'],
    'statuses' => $statuses,
    'risks' => $risks,
    'priorities' => $priorities,
    'types' => $types,
    'members' => $members,
    'actions' => $actions,
    'audit_events' => ['action.created', 'action.approved', 'action.rejected', 'action.edited', 'action.scheduled', 'action.unscheduled', 'action.assigned', 'action.completed_manually', 'action.high_risk_confirmed'],
];
