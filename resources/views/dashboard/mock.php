<?php

/*
 * MAIN DASHBOARD — SAMPLE DATA (not real: nothing was crawled, synced, tracked or aggregated).
 *
 * Expects `$projectRows`, built by dashboard.blade.php ONLY from the projects the signed-in user may access (real name, domain, verified flag, role, URLs).
 * Returns the `$wd` array the dashboard reads. Every SEO figure is derived deterministically from the real project id, so the totals always cover exactly the
 * accessible projects and never mention a project the user cannot open. Unverified projects get no figures (the per-project pages need a verified site).
 * Wiring later: a workspace-level service returns the same shape; delete the `$wd ??=` line in dashboard.blade.php.
 */

use Illuminate\Support\Carbon;

$now = Carbon::now();
$h = fn (int $id, int $salt, int $min, int $max): int => $min + (abs(crc32($id.':'.$salt)) % ($max - $min + 1));

$rows = [];
foreach ($projectRows as $p) {
    $id = $p['id'];
    if (! $p['verified']) {
        $rows[] = $p + ['sample' => null];

        continue;
    }
    $keywords = $h($id, 1, 180, 1450);
    $health = $h($id, 2, 58, 91);
    $rows[] = $p + ['sample' => [
        'health' => $health, 'health_prev' => $health - $h($id, 3, -4, 6),
        'keywords' => $keywords, 'top10' => (int) round($keywords * $h($id, 4, 12, 24) / 100),
        'improved' => (int) round($keywords * $h($id, 5, 18, 30) / 100), 'declined' => (int) round($keywords * $h($id, 6, 6, 15) / 100),
        'position' => $h($id, 7, 80, 190) / 10, 'position_prev' => $h($id, 7, 80, 190) / 10 + $h($id, 8, -9, 14) / 10,
        'competitors' => $h($id, 9, 2, 8), 'clicks' => $h($id, 10, 1800, 14000),
        'audit' => ['completed', 'completed', 'running', 'completed', 'failed'][$h($id, 11, 0, 4)],
        'critical' => $h($id, 12, 0, 6), 'important' => $h($id, 13, 4, 35),
        'recs' => $h($id, 14, 3, 22), 'approvals' => $h($id, 15, 0, 6), 'done' => $h($id, 16, 4, 31), 'reports' => $h($id, 17, 0, 4),
    ]];
}
$ok = array_values(array_filter($rows, fn ($r) => $r['sample'] !== null));
$sum = fn (string $k): int => array_sum(array_map(fn ($r) => $r['sample'][$k], $ok));
$count = count($ok);

// 28 days of organic clicks and impressions (sum over the verified projects), 12 weeks of keyword movement and average position.
$totalClicks = max($sum('clicks'), 1);
$daily = [];
for ($i = 27; $i >= 0; $i--) {
    $n = 27 - $i;
    $day = $now->copy()->startOfDay()->subDays($i + 1);
    $wave = 1 + 0.08 * sin($n / 3.1) + 0.03 * sin($n / 1.4) + $n / 260;
    $wk = (int) $day->format('N') >= 6 ? 0.8 : 1.0;
    $clicks = (int) round($totalClicks / 28 * $wave * $wk);
    $daily[] = ['label' => $day->format('M j'), 'clicks' => $clicks, 'impressions' => (int) round($clicks * 31 * (1 + 0.04 * sin($n / 2.2)))];
}
$weeks = [];
$kwTotal = max($sum('keywords'), 1);
for ($w = 11; $w >= 0; $w--) {
    $n = 11 - $w;
    $weeks[] = [
        'label' => $now->copy()->startOfWeek()->subWeeks($w)->format('M j'),
        'improved' => (int) round($kwTotal * (0.19 + 0.012 * sin($n / 1.7) + $n / 400)),
        'declined' => (int) round($kwTotal * (0.1 + 0.01 * cos($n / 1.9) - $n / 700)),
        'position' => round(($count ? array_sum(array_map(fn ($r) => $r['sample']['position'], $ok)) / $count : 0) + 1.6 - $n * 0.14 + 0.2 * sin($n / 1.3), 1),
    ];
}

// Activity, tasks, alerts and reports are templates attached, in turn, to the user's real verified projects. Sample text.
$pick = fn (int $i): ?array => $count ? $ok[$i % $count] : null;
$at = fn (int $hoursAgo): string => $now->copy()->subHours($hoursAgo)->format('Y-m-d\TH:i');
$link = fn (?array $p, string $route): ?string => $p ? ($p['urls'][$route] ?? null) : null;

$activity = [];
$templates = [
    ['audit', 'SEO audit finished: :n pages checked', 'audit', 4],
    ['keyword', 'Keyword tracking updated: :n keywords refreshed', 'keywords', 7],
    ['competitor', 'Competitor analysis refreshed: :n competitors compared', 'competitors', 12],
    ['ai', 'AI recommendations generated: :n new suggestions', 'recommendations', 20],
    ['approval', ':n SEO actions approved', 'actions', 27],
    ['done', ':n SEO actions completed and verified', 'actions', 40],
    ['report', 'Monthly report generated', 'reports', 52],
    ['verify', 'Website verified', 'project', 70],
];
foreach ($templates as $i => [$type, $text, $route, $hrs]) {
    $p = $pick($i);
    if (! $p) {
        break;
    }
    $activity[] = ['type' => $type, 'project' => $p['name'], 'text' => str_replace(':n', (string) $h($p['id'], 30 + $i, 3, 240), $text), 'at' => $at($hrs), 'url' => $link($p, $route)];
}

$tasks = [];
foreach ($ok as $r) {
    $s = $r['sample'];
    if ($s['approvals'] > 0) {
        $tasks[] = ['kind' => 'approval', 'tone' => 'warning', 'project' => $r['name'], 'text' => $s['approvals'].' SEO '.($s['approvals'] === 1 ? 'action waits' : 'actions wait').' for approval', 'url' => $r['urls']['actions'], 'cta' => 'Review'];
    }
    if ($s['recs'] > 0) {
        $tasks[] = ['kind' => 'recommendation', 'tone' => 'info', 'project' => $r['name'], 'text' => $s['recs'].' recommendations not reviewed yet', 'url' => $r['urls']['recommendations'], 'cta' => 'Open'];
    }
    if ($s['audit'] === 'failed') {
        $tasks[] = ['kind' => 'audit', 'tone' => 'danger', 'project' => $r['name'], 'text' => 'The last SEO audit did not finish. Run it again', 'url' => $r['urls']['audit'], 'cta' => 'Open audit'];
    }
}

$alerts = [];
foreach ($ok as $i => $r) {
    $s = $r['sample'];
    if ($s['critical'] > 0) {
        $alerts[] = ['tone' => 'danger', 'project' => $r['name'], 'title' => $s['critical'].' critical SEO '.($s['critical'] === 1 ? 'issue' : 'issues'), 'text' => 'Found in the latest audit. Fix these first.', 'url' => $r['urls']['audit'], 'at' => $at(5 + $i * 9)];
    }
    if ($s['declined'] > $s['improved'] * 0.45) {
        $alerts[] = ['tone' => 'warning', 'project' => $r['name'], 'title' => 'Rankings are slipping', 'text' => $s['declined'].' keywords lost positions in the last 4 weeks.', 'url' => $r['urls']['keywords'], 'at' => $at(9 + $i * 11)];
    }
    if ($s['audit'] === 'failed') {
        $alerts[] = ['tone' => 'danger', 'project' => $r['name'], 'title' => 'Audit failed', 'text' => 'The last audit could not be completed.', 'url' => $r['urls']['audit'], 'at' => $at(14 + $i * 7)];
    }
}
usort($alerts, fn ($a, $b) => strcmp($b['at'], $a['at']));

$reports = [];
foreach ($ok as $i => $r) {
    if ($r['sample']['reports'] > 0 && count($reports) < 4) {
        $reports[] = ['project' => $r['name'], 'title' => $now->copy()->subMonths($i % 2)->format('F Y').' SEO report', 'at' => $at(30 + $i * 40), 'url' => $r['urls']['reports']];
    }
}

return [
    'meta' => ['generated_at' => $now->format('Y-m-d\TH:i'), 'verified' => $count, 'total' => count($rows)],
    'projects' => $rows,
    'kpi' => [
        'keywords' => $sum('keywords'), 'top10' => $sum('top10'), 'improved' => $sum('improved'), 'declined' => $sum('declined'),
        'position' => $count ? round(array_sum(array_map(fn ($r) => $r['sample']['position'], $ok)) / $count, 1) : null,
        'position_prev' => $count ? round(array_sum(array_map(fn ($r) => $r['sample']['position_prev'], $ok)) / $count, 1) : null,
        'competitors' => $sum('competitors'), 'recs' => $sum('recs'), 'approvals' => $sum('approvals'), 'done' => $sum('done'), 'reports' => $sum('reports'),
        'critical' => $sum('critical'), 'alerts' => count($alerts),
        'audits_ok' => count(array_filter($ok, fn ($r) => $r['sample']['audit'] === 'completed')),
        'audits_running' => count(array_filter($ok, fn ($r) => $r['sample']['audit'] === 'running')),
        'audits_failed' => count(array_filter($ok, fn ($r) => $r['sample']['audit'] === 'failed')),
        'health' => $count ? (int) round(array_sum(array_map(fn ($r) => $r['sample']['health'], $ok)) / $count) : null,
        'health_prev' => $count ? (int) round(array_sum(array_map(fn ($r) => $r['sample']['health_prev'], $ok)) / $count) : null,
    ],
    'daily' => $daily,
    'weeks' => $weeks,
    'activity' => $activity,
    'tasks' => $tasks,
    'alerts' => $alerts,
    'reports' => $reports,
];
