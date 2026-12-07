<?php

namespace Tests\Feature\Audit;

use App\Enums\AnalysisStatus;
use App\Enums\IssueStatus;
use App\Models\Crawl;
use App\Models\CrawlScore;
use App\Models\Issue;
use App\Services\Audit\AuditRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAuditData;
use Tests\TestCase;

/** FR-12 / M3.5: issues are carried from crawl to crawl: new, fixed, regressed, ignored. */
class AuditLifecycleTest extends TestCase
{
    use BuildsAuditData, RefreshDatabase;

    private function analyse(Crawl $crawl): void
    {
        app(AuditRunner::class)->run($crawl);
    }

    /** A crawl of the default project where /a answers $status (and optionally more pages). */
    private function crawlWith(int $status, array $extraPaths = []): Crawl
    {
        $crawl = $this->completedCrawl();
        $this->addPage($crawl, '/', ['depth' => 0, 'canonical_url' => $crawl->project->base_url.'/']);
        $this->addPage($crawl, '/a', ['status_code' => $status]);
        foreach ($extraPaths as $path) {
            $this->addPage($crawl, $path, ['canonical_url' => $crawl->project->base_url.$path]);
        }

        return $crawl;
    }

    private function issueFor(Crawl $crawl, string $rule): ?Issue
    {
        return Issue::query()->where('crawl_id', $crawl->id)->where('rule_code', $rule)->first();
    }

    public function test_first_analysis_creates_open_issues_with_timestamps_and_scores(): void
    {
        $crawl = $this->crawlWith(404);

        $this->analyse($crawl);

        $issue = $this->issueFor($crawl, 'HTTP_4XX');
        $this->assertSame(IssueStatus::Open, $issue->status);
        $this->assertFalse($issue->is_regression);
        $this->assertNotNull($issue->first_seen_at);
        $this->assertEquals($issue->first_seen_at, $issue->last_seen_at);
        $this->assertSame(AnalysisStatus::Completed, $crawl->fresh()->analysis_status);
        $this->assertNotNull($crawl->fresh()->analyzed_at);
        $this->assertNotNull($crawl->score->overall);
        $this->assertSame(1, $crawl->score->counts['new']);
    }

    public function test_an_issue_that_disappears_becomes_fixed_in_the_previous_crawl(): void
    {
        $first = $this->crawlWith(404);
        $this->analyse($first);
        $second = $this->crawlWith(200);
        $this->analyse($second);

        $old = $this->issueFor($first, 'HTTP_4XX');
        $this->assertSame(IssueStatus::Fixed, $old->status);
        $this->assertNotNull($old->fixed_at);
        $this->assertNull($this->issueFor($second, 'HTTP_4XX'));
        $this->assertSame(1, $second->score->counts['fixed']);
    }

    public function test_a_persisting_issue_keeps_its_first_seen_date(): void
    {
        $first = $this->crawlWith(404);
        $this->analyse($first);
        $this->travel(2)->days();
        $second = $this->crawlWith(404);
        $this->analyse($second);

        $carried = $this->issueFor($second, 'HTTP_4XX');
        $this->assertEquals($this->issueFor($first, 'HTTP_4XX')->first_seen_at, $carried->first_seen_at);
        $this->assertTrue($carried->last_seen_at->gt($carried->first_seen_at));
        $this->assertSame(IssueStatus::Open, $this->issueFor($first, 'HTTP_4XX')->status, 'still open: it was not fixed');
        $this->assertSame(0, $second->score->counts['new']);
    }

    public function test_a_fixed_issue_that_returns_is_a_regression(): void
    {
        $this->analyse($this->crawlWith(404));
        $this->analyse($fixed = $this->crawlWith(200));
        $this->analyse($again = $this->crawlWith(404));

        $issue = $this->issueFor($again, 'HTTP_4XX');
        $this->assertTrue($issue->is_regression);
        $this->assertSame(IssueStatus::Open, $issue->status);
        $this->assertSame(1, $again->score->counts['regressed']);
        $this->assertSame(1, $again->score->counts['regressions']);
        $this->assertSame(0, $again->score->counts['new']);
    }

    public function test_an_ignored_issue_stays_ignored_while_it_is_still_present(): void
    {
        $first = $this->crawlWith(404);
        $this->analyse($first);
        $user = $first->project->owner;
        $this->issueFor($first, 'HTTP_4XX')->forceFill(['status' => 'ignored', 'ignore_reason' => 'old campaign page', 'ignored_by' => $user->id, 'ignored_at' => now()])->save();

        $second = $this->crawlWith(404);
        $this->analyse($second);

        $carried = $this->issueFor($second, 'HTTP_4XX');
        $this->assertSame(IssueStatus::Ignored, $carried->status);
        $this->assertSame('old campaign page', $carried->ignore_reason);
        $this->assertSame($user->id, $carried->ignored_by);
        $this->assertSame(IssueStatus::Ignored, $this->issueFor($first, 'HTTP_4XX')->status, 'an ignored issue is not marked fixed');
    }

    public function test_ignored_issues_do_not_lower_the_score(): void
    {
        $crawl = $this->crawlWith(500);
        $this->analyse($crawl);
        $before = $crawl->score->fresh()->technical;
        $this->issueFor($crawl, 'HTTP_5XX')->forceFill(['status' => 'ignored'])->save();

        $this->analyse($crawl);   // re-analysis keeps the user's decision

        $this->assertSame(IssueStatus::Ignored, $this->issueFor($crawl, 'HTTP_5XX')->status);
        $this->assertLessThan($crawl->score->fresh()->technical, $before);
        $this->assertSame(100, $crawl->score->fresh()->technical);
    }

    public function test_running_the_analysis_twice_gives_the_same_issues(): void
    {
        $crawl = $this->crawlWith(404, ['/b']);
        $this->analyse($crawl);
        $ids = Issue::where('crawl_id', $crawl->id)->orderBy('fingerprint')->pluck('fingerprint')->all();
        $score = $crawl->score->overall;

        $this->analyse($crawl);

        $this->assertSame($ids, Issue::where('crawl_id', $crawl->id)->orderBy('fingerprint')->pluck('fingerprint')->all());
        $this->assertSame($score, $crawl->fresh()->score->overall);
        $this->assertSame(1, CrawlScore::where('crawl_id', $crawl->id)->count());
    }

    public function test_a_page_that_was_not_crawled_again_is_not_reported_as_fixed(): void
    {
        $first = $this->crawlWith(404);
        $this->analyse($first);

        // the second crawl was limited and never reached /a
        $second = $this->completedCrawl();
        $this->addPage($second, '/', ['depth' => 0]);
        $this->analyse($second);

        $this->assertSame(IssueStatus::Open, $this->issueFor($first, 'HTTP_4XX')->status);
        $this->assertSame(0, $second->score->counts['fixed']);
    }

    public function test_only_analysed_completed_crawls_are_the_baseline(): void
    {
        $first = $this->crawlWith(404);   // never analysed
        $second = $this->crawlWith(404);

        $this->analyse($second);

        $this->assertNull(app(AuditRunner::class)->previousAnalysed($second));
        $this->assertFalse($this->issueFor($second, 'HTTP_4XX')->is_regression);
        $this->assertSame(0, Issue::where('crawl_id', $first->id)->count());
    }

    public function test_site_wide_issues_follow_the_same_lifecycle(): void
    {
        $first = $this->completedCrawl(attributes: ['site_facts' => ['robots' => 'missing', 'sitemap_checked' => true, 'sitemap_urls' => 3]]);
        $this->addPage($first, '/', ['depth' => 0]);
        $this->analyse($first);
        $second = $this->completedCrawl(attributes: ['site_facts' => ['robots' => 'found', 'sitemap_checked' => true, 'sitemap_urls' => 3]]);
        $this->addPage($second, '/', ['depth' => 0]);
        $this->analyse($second);

        $this->assertNotNull($this->issueFor($first, 'ROBOTS_TXT_MISSING'));
        $this->assertSame(IssueStatus::Fixed, $this->issueFor($first, 'ROBOTS_TXT_MISSING')->status);
        $this->assertNull($this->issueFor($second, 'ROBOTS_TXT_MISSING'));
    }

    public function test_crawls_of_another_project_are_never_compared(): void
    {
        $mine = $this->crawlWith(404);
        $this->analyse($mine);
        $otherProject = $this->auditProject(['domain' => 'other-site.test', 'base_url' => 'https://other-site.test']);
        $other = $this->completedCrawl($otherProject);
        $this->addPage($other, '/', ['depth' => 0]);

        $this->analyse($other);

        $this->assertSame(IssueStatus::Open, $this->issueFor($mine, 'HTTP_4XX')->status, 'a clean crawl of another project must not fix my issues');
        $this->assertSame(0, $other->score->counts['fixed']);
    }
}
