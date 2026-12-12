<?php

/*
 * MODULE 12 (REPORTS) — STATIC FRONTEND SAMPLE DATA (not real: no report was generated, stored, shared, scheduled or emailed).
 *
 * Returns the `$rp` array that every view in resources/views/reports reads. When the Module 12 backend exists (ReportBuilder, GenerateReportJob,
 * `reports` table), the controller passes the same shape as `$rp` and the single `$rp ??= require ...` line in index.blade.php is deleted.
 * Shape: docs/MODULE12_FRONTEND.md. Deterministic; the same fictional site as the other sample data.
 */

use Illuminate\Support\Carbon;

$today = Carbon::now()->startOfDay();
$d = fn (int $back) => $today->copy()->subDays($back)->format('Y-m-d');
$at = fn (int $back, int $h = 9) => $today->copy()->subDays($back)->setTime($h, 12)->format('Y-m-d\TH:i');
$ahead = fn (int $fwd, int $h = 8) => $today->copy()->addDays($fwd)->setTime($h, 0)->format('Y-m-d\TH:i');

$sections = [
    ['key' => 'executive_summary', 'label' => 'Executive summary', 'text' => 'The main numbers and what changed, in plain sentences written from fixed templates (no AI).', 'default' => true],
    ['key' => 'seo_health', 'label' => 'SEO health', 'text' => 'The health score and its five groups.', 'default' => true],
    ['key' => 'technical', 'label' => 'Technical SEO', 'text' => 'Crawl findings: status codes, redirects, indexing.', 'default' => true],
    ['key' => 'on_page', 'label' => 'On-page SEO', 'text' => 'Titles, descriptions, headings and images.', 'default' => true],
    ['key' => 'keywords', 'label' => 'Keyword performance', 'text' => 'Rankings, movers and quick wins.', 'default' => true],
    ['key' => 'traffic', 'label' => 'Organic traffic', 'text' => 'Clicks, impressions, CTR, position, users and sessions.', 'default' => true],
    ['key' => 'content', 'label' => 'Content performance', 'text' => 'Best and weakest pages, thin and duplicate content.', 'default' => false],
    ['key' => 'opportunities', 'label' => 'Opportunities', 'text' => 'Ranked chances to gain clicks.', 'default' => false],
    ['key' => 'completed_actions', 'label' => 'Completed actions', 'text' => 'Changes that were approved, applied and verified.', 'default' => false],
    ['key' => 'recommendations', 'label' => 'Recommendations', 'text' => 'What the AI Assistant suggests next.', 'default' => false],
    ['key' => 'next_steps', 'label' => 'Next steps', 'text' => 'A short, prioritised to-do list.', 'default' => true],
];
$all = array_column($sections, 'key');
$basic = ['executive_summary', 'seo_health', 'keywords', 'traffic', 'next_steps'];

return [
    'project' => ['domain' => 'example-shop.com'],
    'meta' => ['max_in_flight' => 2, 'max_title' => 120, 'max_notes' => 1000, 'max_days' => 366, 'share_default_days' => 14, 'share_max_days' => 90, 'retention_days' => 90, 'logo_max_kb' => 2048],
    'sections' => $sections,
    'statuses' => ['queued' => 'Queued', 'generating' => 'Generating', 'ready' => 'Ready', 'failed' => 'Failed'],
    'members' => [
        ['id' => 1, 'name' => 'Sara Khan', 'role' => 'Owner', 'opted_in' => true],
        ['id' => 2, 'name' => 'Omar Ali', 'role' => 'SEO manager', 'opted_in' => true],
        ['id' => 3, 'name' => 'Lena Park', 'role' => 'Editor', 'opted_in' => false],
        ['id' => 4, 'name' => 'Ravi Rao', 'role' => 'Viewer', 'opted_in' => true],
    ],
    // The numbers the layout preview and the fixed-template executive summary use (same figures as the sample dashboard).
    'facts' => [
        'clicks' => 41820, 'clicks_change' => 9.4, 'impressions' => 1386000, 'impressions_change' => 6.1, 'ctr' => 3.02, 'position' => 12.6, 'position_change' => -0.8,
        'health' => 78, 'health_change' => 4, 'critical' => 4, 'ranking' => 1284, 'top10' => 218, 'quick_wins' => 19, 'actions_done' => 12, 'pages' => 842,
    ],
    'reports' => [
        ['id' => 1, 'title' => 'November 2026 — Monthly SEO report', 'period_start' => $d(43), 'period_end' => $d(14), 'status' => 'ready', 'sections' => $all, 'pages' => 18, 'size_kb' => 1240, 'by' => 'Sara Khan', 'created' => $at(6), 'error' => null, 'notes' => 'Prepared for the monthly review call.', 'share' => ['active' => true, 'expires' => $ahead(9), 'views' => 4], 'scheduled' => false],
        ['id' => 2, 'title' => 'Weekly summary — week 49', 'period_start' => $d(7), 'period_end' => $d(1), 'status' => 'ready', 'sections' => $basic, 'pages' => 6, 'size_kb' => 410, 'by' => 'Scheduled', 'created' => $at(1, 6), 'error' => null, 'notes' => '', 'share' => null, 'scheduled' => true],
        ['id' => 3, 'title' => 'Q3 2026 — Quarterly review', 'period_start' => $d(120), 'period_end' => $d(30), 'status' => 'ready', 'sections' => array_values(array_diff($all, ['recommendations'])), 'pages' => 27, 'size_kb' => 2310, 'by' => 'Omar Ali', 'created' => $at(28), 'error' => null, 'notes' => '', 'share' => ['active' => false, 'expires' => $ahead(-3), 'views' => 11], 'scheduled' => false],
        ['id' => 4, 'title' => 'Technical audit snapshot', 'period_start' => $d(30), 'period_end' => $d(2), 'status' => 'failed', 'sections' => ['executive_summary', 'seo_health', 'technical', 'on_page'], 'pages' => 0, 'size_kb' => 0, 'by' => 'Omar Ali', 'created' => $at(3, 15), 'error' => 'The Technical SEO section could not be built because the latest crawl has no pages. Run a crawl and try again.', 'notes' => '', 'share' => null, 'scheduled' => false],
        ['id' => 5, 'title' => 'Keyword focus — winter range', 'period_start' => $d(60), 'period_end' => $d(1), 'status' => 'ready', 'sections' => ['executive_summary', 'keywords', 'opportunities', 'next_steps'], 'pages' => 9, 'size_kb' => 690, 'by' => 'Sara Khan', 'created' => $at(10), 'error' => null, 'notes' => 'Winter campaign.', 'share' => null, 'scheduled' => false],
        ['id' => 6, 'title' => 'Weekly summary — week 48', 'period_start' => $d(14), 'period_end' => $d(8), 'status' => 'ready', 'sections' => $basic, 'pages' => 6, 'size_kb' => 402, 'by' => 'Scheduled', 'created' => $at(8, 6), 'error' => null, 'notes' => '', 'share' => null, 'scheduled' => true],
        ['id' => 7, 'title' => 'Content performance review', 'period_start' => $d(90), 'period_end' => $d(1), 'status' => 'ready', 'sections' => ['executive_summary', 'content', 'on_page', 'next_steps'], 'pages' => 12, 'size_kb' => 880, 'by' => 'Lena Park', 'created' => $at(15), 'error' => null, 'notes' => '', 'share' => null, 'scheduled' => false],
        ['id' => 8, 'title' => 'October 2026 — Monthly SEO report', 'period_start' => $d(74), 'period_end' => $d(44), 'status' => 'ready', 'sections' => $all, 'pages' => 17, 'size_kb' => 1180, 'by' => 'Sara Khan', 'created' => $at(36), 'error' => null, 'notes' => '', 'share' => null, 'scheduled' => false],
    ],
    'schedules' => [
        ['id' => 1, 'title' => 'Weekly summary', 'frequency' => 'weekly', 'day' => 'monday', 'time' => '06:00', 'sections' => $basic, 'recipients' => [1, 2, 4], 'active' => true, 'next' => $ahead(((8 - (int) $today->format('N')) % 7) ?: 7, 6)],
        ['id' => 2, 'title' => 'Monthly SEO report', 'frequency' => 'monthly', 'day' => '1', 'time' => '07:00', 'sections' => $all, 'recipients' => [1, 2], 'active' => false, 'next' => null],
    ],
    'branding' => ['title' => 'Monthly SEO report', 'subtitle' => 'Search performance and next steps', 'accent' => 'action', 'prepared_by' => 'Example Shop SEO team', 'client' => 'Example Shop Ltd', 'logo_name' => null, 'show_credit' => true, 'can_hide_credit' => false],
];
