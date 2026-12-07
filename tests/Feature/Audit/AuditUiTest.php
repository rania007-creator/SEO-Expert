<?php

namespace Tests\Feature\Audit;

use App\Enums\Role;
use App\Jobs\Audit\AnalyzeCrawlJob;
use App\Models\AuditLog;
use App\Models\Issue;
use App\Services\Audit\AuditRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** FR-12 / FR-18 / FR-45: the audit pages, filters, ignore / reopen, exports. */
class AuditUiTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    public function test_overview_shows_the_score_the_parts_and_the_severity_counts(): void
    {
        [$project, $crawl] = $this->auditedProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertOk()
            ->assertSee('Technical Audit')->assertSee('SEO Health Score')
            ->assertSee('Technical')->assertSee('Performance')->assertSee('On-Page')->assertSee('Content')
            ->assertSee('Not available yet')->assertSee('Authority needs backlink data')
            ->assertSee('Critical')->assertSee('Top Issue Types')->assertSee('Score Trend')
            ->assertSee('What does this mean?');
        $this->assertNotNull($crawl->score->overall);
    }

    public function test_overview_without_a_crawl_explains_what_to_do(): void
    {
        $project = $this->createProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertOk()->assertSee('No audit yet')->assertSee('Go to crawls');
    }

    public function test_overview_shows_the_audit_state_of_a_crawl_that_is_not_analysed(): void
    {
        $project = $this->createProject();
        $running = $this->completedCrawl($project, ['analysis_status' => 'running']);
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertOk()->assertSee('Audit in progress')->assertSee("audit\/crawls\/{$running->id}\/status", false);

        $running->update(['analysis_status' => 'failed', 'analysis_error' => 'Could not finish.']);
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertSee('The audit failed')->assertSee('Could not finish.');

        $running->update(['analysis_status' => null, 'analysis_error' => null]);
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertSee('has not been audited yet');
    }

    public function test_status_endpoint_reports_progress_as_json(): void
    {
        $project = $this->createProject();
        $crawl = $this->completedCrawl($project, ['analysis_status' => 'running']);

        $this->actingAs($project->owner)->getJson("/projects/{$project->id}/audit/crawls/{$crawl->id}/status")
            ->assertOk()->assertJson(['status' => 'running', 'finished' => false])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_issue_types_are_listed_with_affected_counts_and_default_sort(): void
    {
        [$project] = $this->auditedProject();

        $response = $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues")->assertOk();

        $response->assertSeeInOrder(['Server error (5xx)', 'Broken page (4xx)'])   // critical before high
            ->assertSee('Slow server response')->assertSee('Page buried too deep')->assertSee('HTTP_5XX');
    }

    public function test_filters_by_severity_group_status_rule_and_search(): void
    {
        [$project] = $this->auditedProject();
        $base = "/projects/{$project->id}/audit/issues";
        // the rule dropdown lists every title, so the rows are recognised by their link to the issue type
        $row = fn (string $code) => "/audit/issues/type/$code";

        $this->actingAs($project->owner)->get("$base?severity=critical")->assertSee($row('HTTP_5XX'), false)->assertDontSee($row('HTTP_4XX'), false);
        $this->actingAs($project->owner)->get("$base?group=performance")->assertSee($row('SLOW_RESPONSE'), false)->assertDontSee($row('HTTP_5XX'), false);
        $this->actingAs($project->owner)->get("$base?rule=DEEP_PAGE")->assertSee($row('DEEP_PAGE'), false)->assertDontSee($row('SLOW_RESPONSE'), false);
        $this->actingAs($project->owner)->get("$base?q=/boom")->assertSee($row('HTTP_5XX'), false)->assertDontSee($row('HTTP_4XX'), false);
        $this->actingAs($project->owner)->get("$base?status=ignored")->assertSee('No issues match these filters.');
        $this->actingAs($project->owner)->get("$base?severity=critical&q=nothing-like-this")->assertSee('No issues match these filters.');
    }

    public function test_invalid_filter_values_are_ignored_not_errors(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues?severity=zzz&group[]=x&status=%27%3BDROP&sort=bogus&dir=sideways&rule=%27")
            ->assertOk()->assertSee('Server error (5xx)');
    }

    public function test_sorting_by_affected_pages(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $this->addPage($crawl, '/second-slow', ['response_time_ms' => 5000]);
        app(AuditRunner::class)->run($crawl);

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues?sort=affected&dir=desc")
            ->assertSeeInOrder(['Slow server response', 'Server error (5xx)']);
    }

    public function test_issue_types_are_paginated(): void
    {
        [$project, $crawl] = $this->auditedProject();
        foreach (range(1, 40) as $i) {
            DB::table('issues')->insert(['crawl_id' => $crawl->id, 'project_id' => $project->id, 'rule_code' => 'CUSTOM_'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'group' => 'technical', 'severity' => 'low',
                'status' => 'open', 'fingerprint' => sha1("c$i"), 'evidence' => '{"url":"x"}', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues?sort=rule&dir=desc&page=2")->assertOk()->assertSee('CUSTOM_');
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues?page=3")->assertOk();
    }

    public function test_issue_type_detail_explains_the_problem_and_lists_the_evidence(): void
    {
        [$project, $crawl] = $this->auditedProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/type/BROKEN_INTERNAL_LINK?crawl={$crawl->id}")->assertOk()
            ->assertSee('What is this?')->assertSee('Why it matters')->assertSee('How to fix it')
            ->assertSee('Linking pages (1)')->assertSee('https://audit-site.test/gone')->assertSee('Affected Pages');
    }

    public function test_an_unknown_issue_type_is_a_404(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/type/NOT_A_RULE")->assertNotFound();
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/type/lower_case")->assertNotFound();
    }

    public function test_the_page_detail_has_an_issues_panel_and_crawl_pages_link_to_the_audit(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $gone = $crawl->pages()->where('url', 'like', '%/gone')->first();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/pages/{$gone->id}")->assertOk()
            ->assertSee('Problems the audit found on this page (technical, on-page and content).')->assertSee('Broken page (4xx)');
        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}")->assertOk()->assertSee('Technical Audit')->assertSee('View audit');
        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls")->assertOk()->assertSee('Audit Overview');
    }

    public function test_the_sidebar_entry_stays_active_on_audit_pages(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues")->assertOk()
            ->assertSee('aria-current="page"', false)->assertSee('Crawl &amp; Audit', false);
    }

    // ---------------------------------------------------------------- ignore / reopen

    public function test_a_manager_ignores_an_issue_with_a_reason_and_the_score_improves(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $manager = $this->userWithRole($project, Role::SeoManager);
        $issue = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_5XX')->first();
        $before = $crawl->score->technical;

        $this->actingAs($manager)->post("/projects/{$project->id}/audit/issues/{$issue->id}/ignore", ['reason' => 'Legacy page, removed next month'])->assertRedirect();

        $issue->refresh();
        $this->assertSame('ignored', $issue->status->value);
        $this->assertSame('Legacy page, removed next month', $issue->ignore_reason);
        $this->assertSame($manager->id, $issue->ignored_by);
        $this->assertGreaterThan($before, $crawl->score()->first()->technical);
        $log = AuditLog::where('event', 'issue.ignored')->get();
        $this->assertCount(1, $log);
        $this->assertSame(['status' => 'open'], $log[0]->old_values);
        $this->assertSame(['status' => 'ignored'], $log[0]->new_values);
        $this->assertSame('Legacy page, removed next month', $log[0]->meta['reason']);
        $this->assertSame($manager->id, $log[0]->user_id);
    }

    public function test_ignoring_needs_a_reason(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->first();

        foreach (['', 'ab', str_repeat('x', 501)] as $reason) {
            $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/issues/{$issue->id}/ignore", ['reason' => $reason])->assertSessionHasErrors('reason');
        }
        $this->assertSame('open', $issue->fresh()->status->value);
        $this->assertSame(0, AuditLog::where('event', 'issue.ignored')->count());
    }

    public function test_reopening_restores_the_issue_and_is_audited(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_5XX')->first();
        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/issues/{$issue->id}/ignore", ['reason' => 'for now fine']);
        $afterIgnore = $crawl->score()->first()->technical;

        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/issues/{$issue->id}/reopen")->assertRedirect();

        $issue->refresh();
        $this->assertSame('open', $issue->status->value);
        $this->assertNull($issue->ignore_reason);
        $this->assertLessThan($afterIgnore, $crawl->score()->first()->technical);
        $this->assertSame(1, AuditLog::where('event', 'issue.reopened')->count());
    }

    public function test_only_matching_states_can_be_ignored_or_reopened(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->first();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/issues/{$issue->id}/reopen")->assertSessionHas('error');
        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/issues/{$issue->id}/ignore", ['reason' => 'first time']);
        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/issues/{$issue->id}/ignore", ['reason' => 'second time'])->assertSessionHas('error');

        $this->assertSame('first time', $issue->fresh()->ignore_reason);
        $this->assertSame(1, AuditLog::where('event', 'issue.ignored')->count());
    }

    public function test_bulk_ignore_and_reopen_of_one_issue_type(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $this->addPage($crawl, '/boom2', ['status_code' => 502]);
        app(AuditRunner::class)->run($crawl);
        $url = "/projects/{$project->id}/audit/issues/type/HTTP_5XX/bulk?crawl={$crawl->id}";

        $this->actingAs($project->owner)->post($url, ['action' => 'ignore'])->assertSessionHasErrors('reason');
        $this->actingAs($project->owner)->post($url, ['action' => 'ignore', 'reason' => 'known outage pages'])->assertSessionHas('success');

        $this->assertSame(2, Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_5XX')->where('status', 'ignored')->count());
        $this->assertSame(1, AuditLog::where('event', 'issue.ignored')->count());
        $this->assertSame(2, AuditLog::where('event', 'issue.ignored')->first()->meta['count']);

        $this->actingAs($project->owner)->post($url, ['action' => 'reopen'])->assertSessionHas('success');
        $this->assertSame(2, Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_5XX')->where('status', 'open')->count());
    }

    public function test_run_audit_again_queues_the_job_and_is_audited(): void
    {
        Queue::fake();
        [$project, $crawl] = $this->auditedProject();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/crawls/{$crawl->id}/analyze")->assertRedirect();

        Queue::assertPushed(AnalyzeCrawlJob::class);
        $this->assertSame('queued', $crawl->fresh()->analysis_status->value);
        $this->assertSame(1, AuditLog::where('event', 'audit.requested')->count());
        // while it is queued, a second request is refused
        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/crawls/{$crawl->id}/analyze")->assertSessionHas('error');
    }

    public function test_the_notification_banner_is_shown_and_can_be_dismissed(): void
    {
        [$project] = $this->auditedProject();

        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertSee('Audit ready')->assertSee('critical issue');
        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/notifications/dismiss")->assertRedirect();
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit")->assertDontSee('Audit ready');
    }

    // ---------------------------------------------------------------- exports

    public function test_csv_export_has_plain_headings_one_row_per_issue_and_honours_filters(): void
    {
        [$project, $crawl] = $this->auditedProject();

        $csv = $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/export?crawl={$crawl->id}&severity=critical")
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();

        $rows = array_map('str_getcsv', array_filter(explode("\r\n", ltrim($csv, "\xEF\xBB\xBF"))));
        $this->assertSame(['Rule', 'Issue', 'Group', 'Severity', 'Status', 'URL', 'Found', 'Expected', 'Details', 'First Seen', 'Regression', 'Ignore Reason'], $rows[0]);
        $this->assertCount(1 + Issue::where('crawl_id', $crawl->id)->where('severity', 'critical')->count(), $rows);
        $this->assertSame('HTTP_5XX', $rows[1][0]);
        $this->assertSame('Critical', $rows[1][3]);
        foreach ($rows as $row) {
            $this->assertCount(12, $row);
        }
    }

    public function test_csv_export_neutralises_spreadsheet_formulas_in_crawled_text(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_4XX')->first();
        $issue->update(['evidence' => ['url' => $project->base_url.'/x', 'details' => '=HYPERLINK("http://evil.test","click")', 'current' => '+cmd']]);

        $csv = $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/export?crawl={$crawl->id}&rule=HTTP_4XX")->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+cmd", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_json_export_is_valid_and_contains_the_evidence(): void
    {
        [$project, $crawl] = $this->auditedProject();

        $json = $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/export?crawl={$crawl->id}&format=json&rule=HTTP_5XX")
            ->assertOk()->assertHeader('content-type', 'application/json; charset=UTF-8')->streamedContent();

        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('audit-site.test', $data['project']);
        $this->assertCount(1, $data['issues']);
        $this->assertSame('HTTP_5XX', $data['issues'][0]['rule']);
        $this->assertSame('Server error (5xx)', $data['issues'][0]['title']);
        $this->assertSame('https://audit-site.test/boom', $data['issues'][0]['evidence']['url']);
    }

    public function test_an_empty_export_is_still_a_valid_file(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $csv = $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/export?crawl={$crawl->id}&status=fixed")->streamedContent();
        $json = $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/export?crawl={$crawl->id}&status=fixed&format=json")->streamedContent();

        $this->assertCount(1, array_filter(explode("\r\n", ltrim($csv, "\xEF\xBB\xBF"))));
        $this->assertSame([], json_decode($json, true)['issues']);
    }
}
