<?php

declare(strict_types=1);

namespace Tests\Feature\Execution;

use App\Contracts\ExecutionContract;
use App\Enums\ActionStatus as S;
use App\Enums\ActionType;
use App\Enums\Role;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\ActionStatusHistory;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\WebsiteChangeLog;
use App\Services\Actions\ActionExplorer;
use App\Services\Actions\ActionWorkflow;
use App\Services\Actions\PendingIntegrationExecutor;
use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Execution\RollbackService;
use App\Services\Execution\WebsiteExecutor;
use App\Support\Sleeper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\ConnectsWebsite;
use Tests\Concerns\CreatesProjects;
use Tests\Support\FakeWordPressSite;
use Tests\TestCase;

/**
 * Module 10 through Module 9's own ExecuteActionJob (unchanged): approval, lock, stale check and live-page verification stay Module 9's;
 * the website executor applies the change. Websites are simulated (Http::fake); nothing real is contacted.
 */
class WebsiteExecutorTest extends TestCase
{
    use BuildsActions, ConnectsWebsite, CreatesProjects, RefreshDatabase;

    private Project $project;

    private FakeWordPressSite $site;

    /** @param array<string, mixed> $attrs */
    private function setUpSite(array $attrs = [], string $password = FakeWordPressSite::PASSWORD): Action
    {
        $this->project = $this->createProject();
        $this->site = new FakeWordPressSite($this->project->domain, app(FakeHttpFetcher::class));
        $this->site->add(10, '/products/a', ['seo' => ['title' => 'Old title', 'description' => 'Old description', 'canonical' => '']]);
        $this->connectWordPress($this->project, $this->site, [], $password);

        return $this->makeAction($this->project, S::Approved, $attrs);
    }

    private function run_(Action $a): Action
    {
        ExecuteActionJob::dispatchSync($a->id);

        return $a->fresh();
    }

    public function test_tc15_a_title_change_is_applied_verified_and_logged(): void
    {
        $a = $this->run_($this->setUpSite());

        $this->assertSame(S::Completed, $a->status);
        $this->assertSame('verified', $a->verification_status);
        $this->assertSame('New title for A', $this->site->items[10]['seo']['title']);
        $log = WebsiteChangeLog::query()->where('action_id', $a->id)->sole();
        $this->assertSame(['written', 'seo.title', 'Old title', 'New title for A', 'wordpress'], [$log->status, $log->field, $log->previous_value, $log->applied_value, $log->provider]);
        $this->assertSame(ActionRun::query()->where('action_id', $a->id)->where('kind', 'execute')->value('id'), $log->action_run_id);
        $this->assertStringContainsString('POST /wp-json/wp/v2/pages/10 → 200', (string) $log->request_summary);
        $this->assertTrue(AuditLog::query()->where('event', 'action.completed')->where('project_id', $this->project->id)->exists());
    }

    public function test_the_previous_value_is_stored_before_the_write(): void
    {
        $a = $this->setUpSite();
        $seen = null;
        $this->site->beforeWrite = function () use ($a, &$seen) {
            $seen = WebsiteChangeLog::query()->where('action_id', $a->id)->first(['status', 'previous_value'])?->toArray();
        };

        $this->run_($a);

        $this->assertSame(['status' => 'pending', 'previous_value' => 'Old title'], $seen);
    }

    public function test_tc16_bad_credentials_fail_with_a_reason_and_nothing_is_written(): void
    {
        $a = $this->run_($this->setUpSite([], 'wrong password'));

        $this->assertSame(S::Failed, $a->status);
        $this->assertStringContainsString('refused the login', (string) $a->last_error);
        $this->assertSame([], $this->site->writes);
        $this->assertSame('Old title', $this->site->items[10]['seo']['title']);
        $this->assertSame('refused', WebsiteChangeLog::query()->where('action_id', $a->id)->value('status'));
    }

    public function test_tc26_a_second_or_parallel_dispatch_never_writes_twice(): void
    {
        $a = $this->setUpSite();
        // "Parallel": while the first job is writing, a second job for the same action starts.
        $this->site->beforeWrite = function () use ($a) {
            ExecuteActionJob::dispatchSync($a->id);
        };
        $this->run_($a);
        $this->site->beforeWrite = null;
        // "Twice": the same job again after it finished.
        $a = $this->run_($a);

        $this->assertSame(S::Completed, $a->status);
        $this->assertCount(1, $this->site->writes);
        $this->assertSame(1, WebsiteChangeLog::query()->where('action_id', $a->id)->where('status', 'written')->count());
    }

    public function test_tc17_rollback_restores_the_previous_value_and_is_logged(): void
    {
        $a = $this->run_($this->setUpSite());

        $result = app(RollbackService::class)->rollback($a, $this->project->owner, false);
        $a->refresh();

        $this->assertTrue($result->ok(), $result->message);
        $this->assertSame('Old title', $this->site->items[10]['seo']['title']);
        $this->assertSame(S::Completed, $a->status);
        $this->assertNotNull($a->rolled_back_at);
        $this->assertSame('written', WebsiteChangeLog::query()->where('action_id', $a->id)->where('kind', 'rollback')->value('status'));
        $this->assertSame('success', ActionRun::query()->where('action_id', $a->id)->where('kind', 'rollback')->value('status'));
        $this->assertTrue(AuditLog::query()->where('event', 'action.rolled_back')->exists());
        // Only once.
        $this->assertFalse(app(RollbackService::class)->rollback($a, $this->project->owner, false)->ok());
    }

    public function test_rollback_refuses_to_overwrite_a_later_edit_unless_forced(): void
    {
        $a = $this->run_($this->setUpSite());
        $this->site->items[10]['seo']['title'] = 'Edited by hand';

        $refused = app(RollbackService::class)->rollback($a, $this->project->owner, false);
        $this->assertFalse($refused->ok());
        $this->assertStringContainsString('changed on the website', $refused->message);
        $this->assertSame('Edited by hand', $this->site->items[10]['seo']['title']);
        $this->assertTrue(AuditLog::query()->where('event', 'action.rollback_failed')->exists());

        $this->assertTrue(app(RollbackService::class)->rollback($a->fresh(), $this->project->owner, true)->ok());
        $this->assertSame('Old title', $this->site->items[10]['seo']['title']);
    }

    public function test_a_temporary_error_before_any_write_is_retried(): void
    {
        $a = $this->setUpSite();
        $this->site->failWith = 503;
        $this->site->failTimes = 1;

        $a = $this->run_($a);

        $this->assertSame(S::Completed, $a->status);
        $this->assertSame([500], app(Sleeper::class)->sleeps);
        $this->assertCount(1, $this->site->writes);
    }

    public function test_a_write_whose_answer_timed_out_is_never_repeated_and_a_retry_completes_without_writing_again(): void
    {
        $a = $this->setUpSite();
        $this->site->timeoutAfterWrite = true;

        $a = $this->run_($a);
        $this->assertSame(S::Failed, $a->status);
        $this->assertStringContainsString('It was not repeated', (string) $a->last_error);
        $this->assertSame('unknown', WebsiteChangeLog::query()->where('action_id', $a->id)->value('status'));
        $this->assertCount(1, $this->site->writes);

        // A manager retries: the page already shows the approved value, so it is not stale, nothing is written again, and the action completes.
        app(ActionWorkflow::class)->transition($a, S::Approved, $this->project->owner, 'Retry');
        $a = $this->run_($a->fresh());

        $this->assertSame(S::Completed, $a->status, (string) $a->last_error);
        $this->assertSame('verified', $a->verification_status);
        $this->assertCount(1, $this->site->writes);
        $this->assertSame('already', WebsiteChangeLog::query()->where('action_id', $a->id)->latest('id')->value('status'));
    }

    public function test_when_the_website_already_shows_the_value_nothing_is_written(): void
    {
        $a = $this->setUpSite();
        // Set by hand before the run: the live page and the website API already hold the approved value.
        $this->site->items[10]['seo']['title'] = 'New title for A';
        $this->site->add(10, '/products/a', $this->site->items[10]);

        $a = $this->run_($a);

        $this->assertSame(S::Completed, $a->status);
        $this->assertSame([], $this->site->writes);
        $this->assertSame('already', WebsiteChangeLog::query()->where('action_id', $a->id)->value('status'));
    }

    public function test_a_website_that_ignores_the_write_fails_the_action(): void
    {
        $a = $this->setUpSite();
        $this->site->ignoreWrites = true;

        $a = $this->run_($a);

        $this->assertSame(S::Failed, $a->status);
        $this->assertStringContainsString('did not store the new value', (string) $a->last_error);
        $this->assertSame('ignored', WebsiteChangeLog::query()->where('action_id', $a->id)->value('status'));
    }

    public function test_a_page_changed_after_approval_is_not_written(): void
    {
        $a = $this->setUpSite();
        $this->site->items[10]['seo']['title'] = 'Changed by someone';
        $this->site->add(10, '/products/a', $this->site->items[10]);

        $a = $this->run_($a);

        $this->assertSame(S::Failed, $a->status);
        $this->assertStringContainsString('changed after this action was approved', (string) $a->last_error);
        $this->assertSame([], $this->site->writes);
    }

    public function test_a_change_made_on_the_site_between_preview_and_write_is_not_overwritten(): void
    {
        $a = $this->setUpSite();
        $this->site->beforeWrite = function (FakeWordPressSite $site) {
            $site->items[10]['seo']['title'] = 'Edited in the meantime';
        };

        $a = $this->run_($a);

        $this->assertSame(S::Failed, $a->status);
        $this->assertSame('Edited in the meantime', $this->site->items[10]['seo']['title']);
        $this->assertSame('failed', WebsiteChangeLog::query()->where('action_id', $a->id)->value('status'));
    }

    public function test_high_risk_changes_need_the_recorded_confirmation_and_delete_only_moves_to_the_trash(): void
    {
        $a = $this->setUpSite(['type' => ActionType::PageDelete->value, 'risk_level' => 'high', 'proposed_value' => '', 'current_value' => null, 'current_known' => false]);

        $a = $this->run_($a);
        $this->assertSame(S::Failed, $a->status);
        $this->assertStringContainsString('second confirmation', (string) $a->last_error);
        $this->assertSame('publish', $this->site->items[10]['status']);

        app(ActionWorkflow::class)->transition($a, S::Approved, $this->project->owner, 'Retry', ['confirmed_high_risk_at' => now()]);
        $a = $this->run_($a->fresh());

        $this->assertSame(S::Completed, $a->status);
        $this->assertSame('verified', $a->verification_status);
        $this->assertSame('trash', $this->site->items[10]['status']);
        $this->assertSame(['DELETE /wp-json/wp/v2/pages/10'], $this->site->writes);

        $this->assertTrue(app(RollbackService::class)->rollback($a, $this->project->owner, false)->ok());
        $this->assertSame('publish', $this->site->items[10]['status']);
    }

    public function test_writes_per_project_are_rate_limited(): void
    {
        config(['website_execution.writes_per_minute' => 1, 'website_execution.rate_wait_seconds' => 0]);
        $first = $this->run_($this->setUpSite());
        $second = $this->makeAction($this->project, S::Approved, ['type' => ActionType::MetaDescriptionUpdate->value, 'current_value' => 'Old description', 'proposed_value' => 'A new description']);

        $second = $this->run_($second);

        $this->assertSame(S::Completed, $first->status);
        $this->assertSame(S::Failed, $second->status);
        $this->assertStringContainsString('Too many changes', (string) $second->last_error);
        $this->assertCount(1, $this->site->writes);
    }

    public function test_without_a_website_module_9_behaves_exactly_as_before(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Approved);
        $executor = app(ExecutionContract::class);

        $this->assertInstanceOf(WebsiteExecutor::class, $executor);
        $this->assertFalse($executor->available($a));
        $this->assertSame(PendingIntegrationExecutor::MESSAGE, $executor->execute($a)->message);
        $a = $this->run_($a);
        $this->assertSame(S::Approved, $a->status);
        $this->assertSame(PendingIntegrationExecutor::MESSAGE, $a->execution_message);
        $this->assertFalse(app(ActionExplorer::class)->page($project, $project->owner, [])['meta']['integration']);
    }

    public function test_the_action_center_banner_follows_the_projects_real_connection(): void
    {
        $this->setUpSite();
        $other = $this->createProject();

        $this->assertTrue(app(ActionExplorer::class)->page($this->project, $this->project->owner, [])['meta']['integration']);
        $this->assertFalse(app(ActionExplorer::class)->page($other, $other->owner, [])['meta']['integration']);
    }

    public function test_an_unsupported_type_waits_with_a_clear_reason(): void
    {
        $a = $this->setUpSite(['type' => ActionType::RedirectCreate->value, 'risk_level' => 'high', 'proposed_value' => '/new', 'current_value' => null, 'current_known' => false]);

        $a = $this->run_($a);

        $this->assertSame(S::Approved, $a->status);
        $this->assertStringContainsString('no redirect API', (string) app(WebsiteExecutor::class)->unavailableReason($a));
        $this->assertSame([], $this->site->writes);
    }

    public function test_preview_shows_the_exact_change_and_writes_nothing(): void
    {
        $a = $this->setUpSite();

        $p = app(WebsiteExecutor::class)->preview($a);

        $this->assertTrue($p['ok']);
        $this->assertSame(['Old title', 'New title for A', false], [$p['before'], $p['after'], $p['already']]);
        $this->assertSame([], $this->site->writes);
        $this->assertSame(0, WebsiteChangeLog::query()->count());
    }

    public function test_credentials_never_reach_logs_runs_history_or_the_audit_log(): void
    {
        $this->run_($this->setUpSite());
        $secret = str_replace(' ', '', FakeWordPressSite::PASSWORD);
        $basic = base64_encode(FakeWordPressSite::USER.':'.$secret);

        $dump = json_encode([WebsiteChangeLog::all()->toArray(), ActionRun::all()->toArray(), ActionStatusHistory::all()->toArray(), AuditLog::all()->toArray()]);
        foreach ([FakeWordPressSite::PASSWORD, $secret, $basic] as $needle) {
            $this->assertStringNotContainsString($needle, (string) $dump);
        }
    }

    public function test_viewers_cannot_be_the_source_of_a_rollback(): void
    {
        $a = $this->run_($this->setUpSite());
        $viewer = $this->userWithRole($this->project, Role::Viewer);

        $this->actingAs($viewer)->post(route('website.changes.rollback', [$this->project, $a->id]))->assertForbidden();
        $this->assertNull($a->fresh()->rolled_back_at);
    }
}
