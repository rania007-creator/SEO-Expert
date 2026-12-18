<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Enums\ActionStatus as S;
use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\IntegrationStatus;
use App\Models\Alert;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\KeyPageCheck;
use App\Models\Keyword;
use App\Models\Opportunity;
use App\Models\Project;
use App\Services\Actions\ActionWorkflow;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Monitoring\AlertEvaluator;
use App\Services\Monitoring\AlertRules\TrafficDropRule;
use App\Services\Monitoring\KeyPageMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\BuildsGoogleData;
use Tests\Concerns\BuildsMonitoringData;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Guide M11.5 / M11.6: each rule on stored data, auto-resolve, and isolation of a broken rule. */
class AlertRulesTest extends TestCase
{
    use BuildsActions, BuildsGoogleData, BuildsMonitoringData, CreatesProjects, RefreshDatabase;

    private function evaluate(Project $p): array
    {
        return app(AlertEvaluator::class)->evaluate($p);
    }

    private function alerts(Project $p, AlertType $t, string $status = 'open'): Collection
    {
        return Alert::query()->where('project_id', $p->id)->where('type', $t->value)->where('status', $status)->get();
    }

    public function test_first_snapshot_days_without_a_baseline_raise_nothing(): void
    {
        $p = $this->createProject();
        $this->snapshots($p, array_fill(0, 10, 200));   // only 10 days: no 4-week baseline
        $this->evaluate($p);
        $this->assertCount(0, Alert::all());
    }

    public function test_traffic_drop_is_raised_once_and_resolves_when_traffic_recovers(): void
    {
        $p = $this->createProject();
        $this->snapshots($p, array_merge(array_fill(0, 28, 200), array_fill(0, 7, 80)));
        $this->evaluate($p);
        $this->evaluate($p);
        $a = $this->alerts($p, AlertType::TrafficDrop)->sole();
        $this->assertSame(AlertSeverity::Critical, $a->severity);   // a 60 % drop is twice the 30 % threshold
        $this->assertSame(1, $a->occurrences);
        $this->assertSame(560, $a->data['current']);

        $this->snapshots($p, array_merge(array_fill(0, 28, 200), array_fill(0, 7, 200)));
        $this->evaluate($p);
        $this->assertSame('resolved', $a->fresh()->status);
    }

    public function test_a_gap_in_the_data_is_not_a_drop(): void
    {
        $p = $this->createProject();
        $series = array_merge(array_fill(0, 28, 200), array_fill(0, 7, 80));
        $series[10] = null;   // a day without Search Console data in the baseline
        $this->snapshots($p, $series);
        $this->evaluate($p);
        $this->assertCount(0, $this->alerts($p, AlertType::TrafficDrop));
    }

    public function test_new_404_pages_since_the_previous_crawl_raise_one_alert_listing_them(): void
    {
        $p = $this->createProject();
        $c1 = $this->analysedCrawl($p);
        $this->crawledPage($c1, '/old-broken', 404);
        $this->crawledPage($c1, '/a');
        $c2 = $this->analysedCrawl($p);
        $this->crawledPage($c2, '/old-broken', 404);   // already broken before: not new
        $this->crawledPage($c2, '/a', 404);
        $this->crawledPage($c2, '/b', 410);
        $this->evaluate($p);

        $a = $this->alerts($p, AlertType::Errors404Spike)->sole();
        $this->assertSame(2, $a->data['count']);
        $this->assertStringContainsString('/a', $a->message);
        $this->assertStringNotContainsString('old-broken', $a->message);

        $c3 = $this->analysedCrawl($p);   // fixed
        $this->crawledPage($c3, '/a');
        $this->crawledPage($c3, '/b');
        $this->evaluate($p);
        $this->assertSame('resolved', $a->fresh()->status);
    }

    public function test_a_key_page_that_turned_404_between_crawls_is_detected(): void
    {
        $p = $this->createProject();
        $this->insertSearch($p, [$this->searchRow($this->day(3), 'shoes', 'https://'.$p->domain.'/shoes', 40, 400, 3.2)]);
        $fetcher = app(FakeHttpFetcher::class);
        $fetcher->addPage(rtrim($p->base_url, '/').'/', '<html><head><title>Home</title></head><body>ok</body></html>');
        $fetcher->addPage('https://'.$p->domain.'/shoes', '<html><body>gone</body></html>', 404);

        $r = app(KeyPageMonitor::class)->check($p);
        $this->assertSame(['checked' => 2, 'problems' => 1], $r);
        $this->assertSame('not_found', KeyPageCheck::query()->where('url', 'https://'.$p->domain.'/shoes')->value('problem'));
        $this->evaluate($p);
        $a = $this->alerts($p, AlertType::Errors404Spike)->sole();
        $this->assertSame(AlertSeverity::Critical, $a->severity, 'a page with clicks is critical');

        $fetcher->addPage('https://'.$p->domain.'/shoes', '<html><head><meta name="robots" content="noindex"></head><body>back</body></html>');
        app(KeyPageMonitor::class)->check($p);
        $this->evaluate($p);
        $this->assertSame('resolved', $a->fresh()->status);
        $this->assertCount(1, $this->alerts($p, AlertType::NoindexDetected));
    }

    public function test_key_page_checks_skip_unverified_projects_and_foreign_hosts(): void
    {
        $p = $this->createProject(verified: false);
        $this->assertSame(['checked' => 0, 'problems' => 0], app(KeyPageMonitor::class)->check($p));

        $v = $this->createProject();
        $this->insertSearch($v, [$this->searchRow($this->day(2), 'x', 'https://elsewhere.example/page', 50, 500, 2.0)]);
        $this->assertArrayNotHasKey('https://elsewhere.example/page', app(KeyPageMonitor::class)->keyPages($v));
    }

    public function test_failed_action_raises_an_alert_that_resolves_after_a_successful_retry(): void
    {
        $p = $this->createProject();
        $a = $this->makeAction($p, S::Approved);
        $wf = app(ActionWorkflow::class);
        $wf->transition($a, S::Executing, null, null, ['lock_token' => 't']);
        $wf->transition($a->fresh(), S::Failed, null, 'boom', ['last_error' => 'The website said no.'], 'action.failed');
        $this->evaluate($p);
        $alert = $this->alerts($p, AlertType::ExecutionFailed)->sole();
        $this->assertStringContainsString('The website said no.', $alert->message);
        $this->assertSame($a->id, $alert->data['action_id']);

        $wf->transition($a->fresh(), S::Approved, $p->owner, 'retry');
        $this->evaluate($p);
        $this->assertSame('resolved', $alert->fresh()->status);
    }

    public function test_revoked_token_and_failing_sync_raise_integration_alerts(): void
    {
        $p = $this->createProject();
        Integration::query()->create(['project_id' => $p->id, 'provider' => 'semrush', 'status' => IntegrationStatus::Revoked->value, 'last_error' => 'invalid_grant']);
        $g = $this->connectedIntegration($p);
        DB::table('sync_runs')->insert(['integration_id' => $g->id, 'project_id' => $p->id, 'type' => 'incremental', 'status' => 'failed', 'error' => 'quota',
            'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);
        $this->evaluate($p);

        $alerts = $this->alerts($p, AlertType::IntegrationError);
        $this->assertCount(2, $alerts);
        $this->assertSame(AlertSeverity::Critical, $alerts->firstWhere('data.provider', 'semrush')->severity);
        $this->assertStringNotContainsString('access_token', $alerts->pluck('message')->implode(' '));
    }

    public function test_score_drop_and_new_serious_issues_between_two_crawls(): void
    {
        $p = $this->createProject();
        $this->analysedCrawl($p, 82);
        $c2 = $this->analysedCrawl($p, 64);
        $now = now();
        Issue::query()->insert([
            ['crawl_id' => $c2->id, 'project_id' => $p->id, 'rule_code' => 'BROKEN_INTERNAL_LINK', 'group' => 'technical', 'severity' => 'critical', 'status' => 'open', 'is_regression' => false,
                'first_seen_at' => $now, 'last_seen_at' => $now, 'fingerprint' => sha1('a'), 'created_at' => $now, 'updated_at' => $now],
            ['crawl_id' => $c2->id, 'project_id' => $p->id, 'rule_code' => 'TITLE_MISSING', 'group' => 'on_page', 'severity' => 'high', 'status' => 'open', 'is_regression' => false,
                'first_seen_at' => $now->copy()->subDays(9), 'last_seen_at' => $now, 'fingerprint' => sha1('b'), 'created_at' => $now, 'updated_at' => $now],   // old issue
        ]);
        $this->evaluate($p);

        $this->assertStringContainsString('82', $this->alerts($p, AlertType::ScoreDrop)->sole()->title);
        $issue = $this->alerts($p, AlertType::NewTechnicalIssue)->sole();
        $this->assertSame(1, $issue->data['count']);
        $this->assertSame(AlertSeverity::Critical, $issue->severity);
    }

    public function test_ranking_moves_ignore_tiny_volumes(): void
    {
        $p = $this->createProject();
        $end = CarbonImmutable::now()->startOfDay()->subDays(2);
        $k1 = Keyword::query()->create(['project_id' => $p->id, 'keyword' => 'trail shoes', 'normalized' => 'trail shoes', 'is_tracked' => true]);
        $k2 = Keyword::query()->create(['project_id' => $p->id, 'keyword' => 'rare term', 'normalized' => 'rare term', 'is_tracked' => true]);
        $k3 = Keyword::query()->create(['project_id' => $p->id, 'keyword' => 'road shoes', 'normalized' => 'road shoes', 'is_tracked' => true]);
        foreach (range(0, 13) as $i) {
            $recent = $i < 7;
            foreach ([[$k1, $recent ? 12.0 : 4.0, 30], [$k2, $recent ? 40.0 : 5.0, 1], [$k3, $recent ? 3.0 : 11.0, 30]] as [$k, $pos, $impr]) {
                DB::table('keyword_rankings')->insert(['keyword_id' => $k->id, 'project_id' => $p->id, 'date' => $end->subDays($i)->toDateString(), 'position' => $pos,
                    'clicks' => 1, 'impressions' => $impr, 'ctr' => 0.03, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->evaluate($p);

        $drop = $this->alerts($p, AlertType::RankingDrop)->sole();
        $this->assertSame(1, $drop->data['count'], 'the tiny-volume keyword is ignored');
        $this->assertSame('trail shoes', $drop->data['keywords'][0]['keyword']);
        $this->assertSame('road shoes', $this->alerts($p, AlertType::RankingGain)->sole()->data['keywords'][0]['keyword']);
    }

    public function test_new_high_score_quick_wins_raise_an_info_alert(): void
    {
        $p = $this->createProject();
        Opportunity::query()->create(['project_id' => $p->id, 'type' => 'quick_win', 'subject_hash' => sha1('q'), 'query' => 'blue shoes', 'score' => 85, 'priority' => 'high', 'status' => 'open', 'detected_at' => now()->subDay(), 'evidence' => 'Position 8 with 900 impressions.']);
        Opportunity::query()->create(['project_id' => $p->id, 'type' => 'quick_win', 'subject_hash' => sha1('r'), 'query' => 'weak one', 'score' => 30, 'priority' => 'low', 'status' => 'open', 'detected_at' => now()->subDay(), 'evidence' => 'Position 8 with 900 impressions.']);
        $this->evaluate($p);
        $a = $this->alerts($p, AlertType::NewOpportunity)->sole();
        $this->assertSame(AlertSeverity::Info, $a->severity);
        $this->assertSame(1, $a->data['count']);
    }

    public function test_a_broken_rule_does_not_stop_the_others_and_projects_stay_isolated(): void
    {
        $p = $this->createProject();
        $other = $this->createProject();
        $this->app->bind(TrafficDropRule::class, fn () => new class extends TrafficDropRule
        {
            public function evaluate(Project $project): array
            {
                throw new \RuntimeException('broken');
            }
        });
        $this->snapshots($other, array_merge(array_fill(0, 28, 200), array_fill(0, 7, 80)));
        $a = $this->makeAction($p, S::Approved);
        app(ActionWorkflow::class)->transition($a, S::Executing, null, null, ['lock_token' => 't']);
        app(ActionWorkflow::class)->transition($a->fresh(), S::Failed, null, 'x', ['last_error' => 'x'], 'action.failed');

        $r = $this->evaluate($p);
        $this->assertSame(1, $r['errors']);
        $this->assertCount(1, $this->alerts($p, AlertType::ExecutionFailed));
        $this->assertCount(0, Alert::query()->where('project_id', $other->id)->get(), 'nothing is evaluated for the other project');
    }
}
