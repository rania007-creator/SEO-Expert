<?php

/**
 * tools/progress.php  —  recalculates PROGRESS.md percentages.
 * Usage (from project root):  php tools/progress.php
 *
 * Rules:
 *  - A module section starts with a heading line:  ## Module N — Title   (N = 0..13) or  ## Extension EN — Title
 *  - Every task is a checklist line:  - [ ] text   or   - [x] text
 *  - Module % = done / total tasks in that module (rounded down).
 *  - Overall % = done / total tasks across all modules (task-weighted).
 *  - The summary table between the two marker comments is rewritten automatically.
 */
$file = __DIR__.'/../PROGRESS.md';
if (! is_file($file)) {
    fwrite(STDERR, "PROGRESS.md not found\n");
    exit(1);
}
$lines = file($file, FILE_IGNORE_NEW_LINES);
$mods = [];
$cur = null;
$inSummary = false;
foreach ($lines as $l) {
    if (str_contains($l, '<!-- PROGRESS:START -->')) {
        $inSummary = true;

        continue;
    }
    if (str_contains($l, '<!-- PROGRESS:END -->')) {
        $inSummary = false;

        continue;
    }
    if ($inSummary) {
        continue;
    }
    if (preg_match('/^## ((Module|Extension) [A-Z]?\d+)\s*[—-]\s*(.+)$/u', $l, $m)) {
        $cur = $m[1];
        $mods[$cur] = ['title' => trim($m[3]), 'done' => 0, 'total' => 0];

        continue;
    }
    if ($cur && preg_match('/^\s*- \[( |x|X)\] /', $l, $m)) {
        $mods[$cur]['total']++;
        if (strtolower($m[1]) === 'x') {
            $mods[$cur]['done']++;
        }
    }
}
$pct = fn ($d, $t) => $t ? intdiv($d * 100, $t) : 0;
$bar = function (int $p): string {
    $f = intdiv($p, 5);

    return '['.str_repeat('#', $f).str_repeat('.', 20 - $f).']';
};
$D = array_sum(array_column($mods, 'done'));
$T = array_sum(array_column($mods, 'total'));
$out = ['<!-- PROGRESS:START -->', '',
    '**Overall progress: '.$pct($D, $T).'%** ('.$D.' / '.$T.' tasks) '.$bar($pct($D, $T)),
    '', '| Module | Status | Progress | Tasks |', '|---|---|---|---|'];
foreach ($mods as $k => $v) {
    $p = $pct($v['done'], $v['total']);
    $status = $p === 100 ? 'DONE' : ($p === 0 ? 'Pending' : 'In progress');
    $out[] = "| $k — {$v['title']} | $status | $p% {$bar($p)} | {$v['done']}/{$v['total']} |";
}
$out[] = '';
$out[] = '_Last recalculated: '.gmdate('Y-m-d H:i').' UTC_';
$out[] = '';
$out[] = '<!-- PROGRESS:END -->';
$new = [];
$replaced = false;
$skip = false;
foreach ($lines as $l) {
    if (str_contains($l, '<!-- PROGRESS:START -->')) {
        array_push($new, ...$out);
        $skip = true;
        $replaced = true;

        continue;
    }
    if (str_contains($l, '<!-- PROGRESS:END -->')) {
        $skip = false;

        continue;
    }
    if (! $skip) {
        $new[] = $l;
    }
}
if (! $replaced) {
    fwrite(STDERR, "Markers missing in PROGRESS.md\n");
    exit(1);
}
file_put_contents($file, implode("\n", $new)."\n");
echo 'Overall: '.$pct($D, $T)."% ($D/$T)\n";
foreach ($mods as $k => $v) {
    echo str_pad($k, 14).str_pad($pct($v['done'], $v['total']).'%', 6)."{$v['done']}/{$v['total']}\n";
}
