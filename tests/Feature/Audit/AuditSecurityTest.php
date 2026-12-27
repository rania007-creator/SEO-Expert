<?php

namespace Tests\Feature\Audit;

use App\Enums\Role;
use App\Models\Issue;
use App\Models\ProjectUser;
use App\Models\User;
use App\Notifications\CrawlAnalyzed;
use App\Services\Audit\AuditRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\BuildsAuditedProject;
use Tests\TestCase;

/** Project isolation, escaping, injection and mass-assignment for the audit routes. */
class AuditSecurityTest extends TestCase
{
    use BuildsAuditedProject, RefreshDatabase;

    private function otherProject(): array
    {
        $project = $this->createProject(attributes: ['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        $crawl = $this->completedCrawl($project);
        $this->addPage($crawl, '/secret-broken-page', ['status_code' => 404]);
        app(AuditRunner::class)->run($crawl);

        return [$project, $crawl->refresh()];
    }

    public function test_issue_ids_of_another_project_are_404_for_ignore_and_reopen(): void
    {
        [$mine] = $this->auditedProject();
        [, $theirCrawl] = $this->otherProject();
        $theirIssue = Issue::where('crawl_id', $theirCrawl->id)->first();

        $this->actingAs($mine->owner)->post("/projects/{$mine->id}/audit/issues/{$theirIssue->id}/ignore", ['reason' => 'sneaky reason'])->assertNotFound();
        $this->actingAs($mine->owner)->post("/projects/{$mine->id}/audit/issues/{$theirIssue->id}/reopen")->assertNotFound();
        $this->assertSame('open', $theirIssue->fresh()->status->value);
    }

    public function test_a_crawl_of_another_project_is_404_everywhere_it_can_be_named(): void
    {
        [$mine] = $this->auditedProject();
        [, $theirCrawl] = $this->otherProject();
        $base = "/projects/{$mine->id}/audit";

        foreach (["$base?crawl={$theirCrawl->id}", "$base/issues?crawl={$theirCrawl->id}", "$base/issues/type/HTTP_4XX?crawl={$theirCrawl->id}", "$base/issues/export?crawl={$theirCrawl->id}"] as $url) {
            $this->actingAs($mine->owner)->get($url)->assertNotFound();
        }
        $this->actingAs($mine->owner)->get("$base/crawls/{$theirCrawl->id}/status")->assertNotFound();
        $this->actingAs($mine->owner)->post("$base/crawls/{$theirCrawl->id}/analyze")->assertNotFound();
        $this->actingAs($mine->owner)->post("$base/issues/type/HTTP_4XX/bulk?crawl={$theirCrawl->id}", ['action' => 'ignore', 'reason' => 'sneaky reason'])->assertNotFound();
        $this->assertSame(0, Issue::where('crawl_id', $theirCrawl->id)->where('status', 'ignored')->count());
    }

    public function test_a_malformed_crawl_parameter_is_a_404_not_an_error(): void
    {
        [$project] = $this->auditedProject();

        foreach (['abc', '1;DROP', '-5', '1e3', '99999999'] as $value) {
            $this->actingAs($project->owner)->get("/projects/{$project->id}/audit?crawl=".urlencode($value))->assertNotFound();
        }
    }

    public function test_the_export_contains_only_the_current_projects_rows(): void
    {
        [$mine, $myCrawl] = $this->auditedProject();
        $this->otherProject();

        $csv = $this->actingAs($mine->owner)->get("/projects/{$mine->id}/audit/issues/export?crawl={$myCrawl->id}")->streamedContent();
        $json = $this->actingAs($mine->owner)->get("/projects/{$mine->id}/audit/issues/export?crawl={$myCrawl->id}&format=json")->streamedContent();

        $this->assertStringNotContainsString('other-site.test', $csv);
        $this->assertStringNotContainsString('secret-broken-page', $json);
        $this->assertStringContainsString('audit-site.test/boom', $csv);
    }

    public function test_a_member_of_two_projects_sees_each_projects_issues_separately(): void
    {
        [$mine] = $this->auditedProject();
        [$other, $theirCrawl] = $this->otherProject();
        $this->userWithRole($other, Role::Viewer);   // unrelated viewer
        $both = $other->owner;
        ProjectUser::create(['project_id' => $mine->id, 'user_id' => $both->id, 'role' => 'viewer']);

        $this->actingAs($both)->get("/projects/{$mine->id}/audit/issues/type/HTTP_4XX")->assertOk()->assertSee('audit-site.test/gone')->assertDontSee('secret-broken-page');
        $this->actingAs($both)->get("/projects/{$other->id}/audit/issues/type/HTTP_4XX")->assertOk()->assertSee('secret-broken-page')->assertDontSee('audit-site.test/gone');
    }

    public function test_evidence_from_the_crawled_site_is_escaped(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_4XX')->first();
        $issue->update(['evidence' => [
            'url' => $project->base_url.'/<script>alert(1)</script>', 'current' => '<img src=x onerror=alert(2)>', 'expected' => '"><svg onload=alert(3)>',
            'details' => '<b>bold</b>', 'path' => [['url' => '<script>hop()</script>', 'status' => '<i>301</i>']],
            'linking_pages' => [['url' => '<script>from()</script>', 'anchor' => '<u>a</u>']],
        ]]);

        foreach (['/audit/issues/type/HTTP_4XX', '/audit/issues/type/HTTP_4XX?q=script'] as $path) {
            $html = $this->actingAs($project->owner)->get("/projects/{$project->id}$path")->assertOk()->getContent();
            foreach (['<script>alert(1)', '<img src=x', '<svg onload', '<b>bold', '<script>hop', '<script>from', '<i>301', '<u>a'] as $raw) {
                $this->assertStringNotContainsString($raw, $html, "unescaped: $raw");
            }
            $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);
        }
    }

    public function test_page_text_in_the_page_detail_issue_panel_is_escaped(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $page = $crawl->pages()->where('url', 'like', '%/gone')->first();
        Issue::where('page_id', $page->id)->update(['evidence' => ['url' => $page->url, 'details' => '<script>steal()</script>']]);

        $this->actingAs($project->owner)->get("/projects/{$project->id}/crawls/{$crawl->id}/pages/{$page->id}")->assertOk()->assertDontSee('<script>steal()', false)->assertSee('&lt;script&gt;steal()', false);
    }

    public function test_sql_injection_strings_in_filters_are_harmless(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $count = Issue::count();
        $evil = ["' OR 1=1 --", '1; DROP TABLE issues; --', "%' UNION SELECT * FROM users --", '\\', '%', '_'];

        foreach ($evil as $value) {
            foreach (['q', 'severity', 'group', 'status', 'rule', 'sort', 'dir', 'change'] as $key) {
                $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues?".http_build_query([$key => $value]))->assertOk();
                // 48 exports in one test exceed the 30/min `exports` limiter (Module 12); reset only that counter
                RateLimiter::clear(md5('exports'.'exports:'.$project->owner->id));
                $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues/export?".http_build_query([$key => $value, 'crawl' => $crawl->id]))->assertOk();
            }
        }
        $this->assertSame($count, Issue::count());
        // a LIKE wildcard in the search box is a literal character, not "match everything"
        $this->actingAs($project->owner)->get("/projects/{$project->id}/audit/issues?q=%25")->assertSee('No issues match these filters.');
    }

    public function test_ignoring_cannot_change_other_columns_through_the_request(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->where('rule_code', 'HTTP_4XX')->first();

        $this->actingAs($project->owner)->post("/projects/{$project->id}/audit/issues/{$issue->id}/ignore", [
            'reason' => 'accepted for now', 'severity' => 'info', 'project_id' => 999, 'crawl_id' => 999, 'status' => 'fixed', 'rule_code' => 'X', 'ignored_by' => 999,
        ])->assertRedirect();

        $fresh = $issue->fresh();
        $this->assertSame('high', $fresh->severity->value);
        $this->assertSame($project->id, $fresh->project_id);
        $this->assertSame($crawl->id, $fresh->crawl_id);
        $this->assertSame('ignored', $fresh->status->value);
        $this->assertSame('HTTP_4XX', $fresh->rule_code);
        $this->assertSame($project->owner_id, $fresh->ignored_by);
    }

    public function test_every_audit_route_requires_csrf_for_writes(): void
    {
        [$project, $crawl] = $this->auditedProject();
        $issue = Issue::where('crawl_id', $crawl->id)->first();
        $this->app['env'] = 'production';   // the CSRF middleware is skipped while running unit tests unless forced
        $this->withMiddleware();
        $user = $project->owner;

        foreach (["/projects/{$project->id}/audit/issues/{$issue->id}/ignore", "/projects/{$project->id}/audit/issues/{$issue->id}/reopen", "/projects/{$project->id}/audit/crawls/{$crawl->id}/analyze"] as $url) {
            $this->actingAs($user)->post($url, ['reason' => 'a reason'])->assertStatus(419);
        }
        $this->actingAs($user)->patch("/projects/{$project->id}/audit/settings", ['slow_ms' => 2000])->assertStatus(419);
    }

    public function test_notifications_of_other_users_and_projects_are_not_touched_by_dismiss(): void
    {
        [$mine] = $this->auditedProject();
        [$other] = $this->otherProject();
        $stranger = User::factory()->create();
        $stranger->notify(new CrawlAnalyzed($other->crawls()->first(), 90, 0));
        $ownerOther = $other->owner;

        $this->actingAs($mine->owner)->post("/projects/{$mine->id}/audit/notifications/dismiss");

        $this->assertSame(1, $stranger->unreadNotifications()->count());
        $this->assertSame(1, $ownerOther->unreadNotifications()->count(), 'another project owner keeps their unread notification');
        $this->assertSame(0, $mine->owner->unreadNotifications()->count());
    }
}
