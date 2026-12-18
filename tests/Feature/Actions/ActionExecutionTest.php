<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Contracts\ExecutionContract;
use App\Enums\ActionStatus as S;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\ActionStatusHistory;
use App\Services\Actions\ActionStaleness;
use App\Services\Actions\ActionVerifier;
use App\Services\Actions\ActionWorkflow;
use App\Services\Crawler\FakeHttpFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Execution, verification, failure, duplicate prevention, scheduling and timeouts (the executor is a fake: no real website exists in tests). */
class ActionExecutionTest extends TestCase
{
    use BuildsActions, CreatesProjects, RefreshDatabase;

    private function page(string $title, ?string $meta = null): string
    {
        return '<html><head><title>'.$title.'</title>'.($meta ? '<meta name="description" content="'.$meta.'">' : '').'</head><body><h1>Hi</h1></body></html>';
    }

    private function run_(Action $a): void
    {
        (new ExecuteActionJob($a->id))->handle(app(ExecutionContract::class), app(ActionWorkflow::class), app(ActionVerifier::class), app(ActionStaleness::class));
    }

    private function approved(array $attrs = []): Action
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Approved, $attrs);
        // The page as the crawler saw it, so the stale check agrees.
        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->page('Old title'));

        return $a;
    }

    public function test_success_is_completed_only_after_the_live_page_shows_the_change(): void
    {
        $exec = $this->fakeExecutor();
        $a = $this->approved();
        // The first read (stale check) sees the old page; afterwards the site shows the new title.
        $fetcher = app(FakeHttpFetcher::class);
        $this->app->instance(ActionStaleness::class, new class($a, $fetcher, $this) extends ActionStaleness
        {
            public function __construct(private Action $a, private FakeHttpFetcher $f, private $t) {}

            public function isStale(Action $action): ?bool
            {
                $r = false;
                $this->f->addPage($action->target_ref, '<html><head><title>New title for A</title></head><body></body></html>');

                return $r;
            }
        });
        $this->run_($a);

        $fresh = $a->fresh();
        $this->assertSame([S::Completed, 'verified', 1, null], [$fresh->status, $fresh->verification_status, $fresh->attempts, $fresh->last_error]);
        $this->assertNotNull($fresh->completed_at);
        $this->assertNotNull($fresh->executed_at);
        $this->assertSame(1, $exec->calls);
        $run = ActionRun::query()->where('action_id', $a->id)->firstOrFail();
        $this->assertSame(['success', 'verified'], [$run->status, $run->verification]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.completed', 'subject_id' => $a->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.verified', 'subject_id' => $a->id]);
        $this->assertSame(['executing', 'completed'], ActionStatusHistory::query()->where('action_id', $a->id)->whereIn('to_status', ['executing', 'completed'])->whereColumn('from_status', '<>', 'to_status')->orderBy('id')->pluck('to_status')->all());
    }

    public function test_a_site_that_does_not_show_the_change_is_a_failure_not_a_success(): void
    {
        $this->fakeExecutor();   // the executor says "applied", the live page still has the old title
        $a = $this->approved();
        $this->run_($a);

        $fresh = $a->fresh();
        $this->assertSame([S::Failed, 'failed'], [$fresh->status, $fresh->verification_status]);
        $this->assertStringContainsString('live page does not show it', (string) $fresh->last_error);
        $this->assertNull($fresh->completed_at);
    }

    public function test_an_unreachable_site_gives_an_inconclusive_verification_not_a_verified_one(): void
    {
        $this->fakeExecutor();
        $a = $this->approved();
        app(FakeHttpFetcher::class)->addError($a->target_ref);   // after the stale check, the site is down: simulate by erroring from the start
        $this->run_($a);

        // The stale check cannot tell (null), the write goes ahead, verification cannot read the page.
        $fresh = $a->fresh();
        $this->assertSame([S::Completed, 'inconclusive'], [$fresh->status, $fresh->verification_status]);
        $this->assertStringContainsString('could not be checked', (string) $fresh->verification_note);
    }

    public function test_executor_failure_is_recorded_with_the_reason_and_can_be_retried(): void
    {
        $this->fakeExecutor('failure');
        $a = $this->approved();
        $this->run_($a);

        $fresh = $a->fresh();
        $this->assertSame([S::Failed, 1, null], [$fresh->status, $fresh->attempts, $fresh->lock_token]);
        $this->assertSame('The website refused the change (401).', $fresh->last_error);
        $this->assertSame('failed', ActionRun::query()->where('action_id', $a->id)->value('status'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.failed', 'subject_id' => $a->id]);

        Queue::fake();   // the retry goes back to Approved and queues the job again
        $this->actingAs($fresh->project->owner)->postJson("/projects/{$fresh->project_id}/actions/{$a->id}/retry")->assertOk();
        $this->assertSame(S::Approved, $a->fresh()->status);
        Queue::assertPushedOn('execution', ExecuteActionJob::class);
    }

    public function test_an_exception_never_leaves_the_action_executing(): void
    {
        $this->fakeExecutor('throw');
        $a = $this->approved();
        $this->run_($a);

        $this->assertSame(S::Failed, $a->fresh()->status);
        $this->assertStringContainsString('connection reset', (string) $a->fresh()->last_error);
    }

    public function test_the_queue_failure_handler_fails_a_stuck_execution(): void
    {
        $a = $this->makeAction($this->createProject(), S::Executing);
        (new ExecuteActionJob($a->id))->failed(new \RuntimeException('Job timed out'));

        $this->assertSame(S::Failed, $a->fresh()->status);
    }

    public function test_an_action_executes_at_most_once(): void
    {
        $exec = $this->fakeExecutor();
        $a = $this->approved();
        $this->run_($a);
        $this->run_($a);   // a second job for the same action (double dispatch)
        $this->run_($a);

        $this->assertSame(1, $exec->calls);
        $this->assertSame(1, ActionRun::query()->where('action_id', $a->id)->count());
    }

    public function test_nothing_runs_without_an_approval_or_with_a_changed_value(): void
    {
        $exec = $this->fakeExecutor();
        $project = $this->createProject();
        $pending = $this->makeAction($project, S::PendingApproval);
        $rejected = $this->makeAction($project, S::Rejected);
        $this->run_($pending);
        $this->run_($rejected);

        $tampered = $this->approved();
        Action::query()->whereKey($tampered->id)->update(['edited_value' => 'Changed after approval']);   // bypasses the workflow on purpose
        $this->run_($tampered);

        $this->assertSame(0, $exec->calls);
        $this->assertSame([S::PendingApproval, S::Rejected, S::Approved], [$pending->fresh()->status, $rejected->fresh()->status, $tampered->fresh()->status]);
        $this->assertStringContainsString('does not match', (string) $tampered->fresh()->execution_message);
    }

    public function test_an_unverified_project_is_never_written_to(): void
    {
        $exec = $this->fakeExecutor();
        $project = $this->createProject(verified: false);
        $a = $this->makeAction($project, S::Approved);
        $this->run_($a);

        $this->assertSame([0, S::Approved], [$exec->calls, $a->fresh()->status]);
        $this->assertStringContainsString('not verified', (string) $a->fresh()->execution_message);
    }

    public function test_without_an_integration_the_action_stays_approved_and_says_why(): void
    {
        $a = $this->approved();   // the default PendingIntegrationExecutor
        $this->run_($a);

        $this->assertSame(S::Approved, $a->fresh()->status);
        $this->assertSame('Connect a website integration to execute this action.', $a->fresh()->execution_message);
        $this->assertSame('blocked', ActionRun::query()->where('action_id', $a->id)->value('status'));
    }

    public function test_a_page_that_changed_after_approval_is_not_overwritten(): void
    {
        $exec = $this->fakeExecutor();
        $a = $this->approved(['current_value' => 'Old title']);
        app(FakeHttpFetcher::class)->addPage($a->target_ref, $this->page('Somebody edited this meanwhile'));
        $this->run_($a);

        $this->assertSame(0, $exec->calls);
        $this->assertSame(S::Failed, $a->fresh()->status);
        $this->assertStringContainsString('changed after this action was approved', (string) $a->fresh()->last_error);
    }

    public function test_dispatch_due_queues_due_actions_only_with_an_integration_and_a_verified_project(): void
    {
        Queue::fake();
        $project = $this->createProject();
        $due = $this->makeAction($project, S::Scheduled);
        $due->forceFill(['scheduled_for' => now()->subMinute()])->save();
        $later = $this->makeAction($project, S::Scheduled);
        $unverified = $this->makeAction($this->createProject(verified: false), S::Scheduled);
        $unverified->forceFill(['scheduled_for' => now()->subMinute()])->save();

        Artisan::call('actions:dispatch-due');
        Queue::assertNothingPushed();   // no integration: paused, schedule kept
        $this->assertSame(S::Scheduled, $due->fresh()->status);

        $this->fakeExecutor();
        Artisan::call('actions:dispatch-due');
        Queue::assertPushed(ExecuteActionJob::class, 1);
        Queue::assertPushed(ExecuteActionJob::class, fn ($j) => $j->actionId === $due->id);
        $this->assertNotSame($later->id, $due->id);
    }

    public function test_a_scheduled_action_does_not_run_before_its_time(): void
    {
        $exec = $this->fakeExecutor();
        $a = $this->makeAction($this->createProject(), S::Scheduled);   // scheduled a day ahead
        $this->run_($a);

        $this->assertSame([0, S::Scheduled], [$exec->calls, $a->fresh()->status]);
    }

    public function test_dispatch_due_fails_executions_that_never_finished(): void
    {
        $a = $this->makeAction($this->createProject(), S::Executing);
        $a->forceFill(['executed_at' => now()->subMinutes(30)])->save();
        $fresh = $this->makeAction($a->project, S::Executing);

        Artisan::call('actions:dispatch-due');

        $this->assertSame([S::Failed, S::Executing], [$a->fresh()->status, $fresh->fresh()->status]);
        $this->assertSame('The execution timed out.', $a->fresh()->last_error);
    }
}
