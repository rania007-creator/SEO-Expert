<?php

declare(strict_types=1);

namespace App\Jobs\Actions;

use App\Contracts\ExecutionContract;
use App\Enums\ActionStatus as S;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\User;
use App\Notifications\ActionNotification;
use App\Services\Actions\ActionStaleness;
use App\Services\Actions\ActionVerifier;
use App\Services\Actions\ActionWorkflow;
use App\Services\Actions\InvalidTransition;
use App\Services\Monitoring\VerificationService;
use App\Support\Sleeper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs one approved action (guide M9.6, queue `execution`). It executes at most once: the move to `executing` is a locked status change, so a second
 * job (double dispatch, scheduler plus "Approve & run") finds the action already claimed and stops. "Completed" is written only after the executor
 * confirmed the write AND the live page was checked; a failed check or an exception ends in "failed" with the reason. Retrying is a manager decision
 * (attempt limit in config), never an automatic loop that could write twice.
 */
class ExecuteActionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $actionId)
    {
        $this->onQueue('execution');
    }

    public function handle(ExecutionContract $executor, ActionWorkflow $workflow, ActionVerifier $verifier, ActionStaleness $stale): void
    {
        $action = Action::query()->with('project')->find($this->actionId);
        if ($action === null || ! in_array($action->status, [S::Approved, S::Scheduled], true)) {
            return;   // already running, finished or cancelled: never run twice
        }
        if ($action->status === S::Scheduled && $action->scheduled_for !== null && $action->scheduled_for->isFuture()) {
            return;
        }
        if (! $action->project->isVerified()) {
            $this->blocked($action, __('The website is not verified, so nothing is executed.'));

            return;
        }
        if ($action->approved_by === null || $action->approved_value_hash !== Action::hashValue($action->effectiveValue())) {
            $this->blocked($action, __('The approval does not match the proposed value. Approve it again.'));

            return;
        }
        if (! $executor->available($action)) {
            $this->blocked($action, __('Connect a website integration to execute this action.'));

            return;
        }

        $token = Str::random(32);
        $run = null;
        try {
            $workflow->transition($action, S::Executing, null, __('Execution started'), ['lock_token' => $token, 'executed_at' => now(), 'attempts' => $action->attempts + 1, 'last_error' => null, 'execution_message' => null]);
            $run = ActionRun::create(['action_id' => $action->id, 'kind' => 'execute', 'status' => 'running', 'started_at' => now()]);
        } catch (InvalidTransition) {
            return;   // another worker claimed it first
        }

        try {
            if (! $stale->captureBaseline($action)) {
                $this->fail($workflow, $action, $run, __('The current value on the page could not be read, so it cannot be stored before the change. Try again when the website is reachable.'));

                return;
            }
            if ($stale->isStale($action) === true) {
                $this->fail($workflow, $action, $run, __('The page changed after this action was approved. Review it again before retrying.'));

                return;
            }
            $result = $executor->execute($action);
            if (! $result->ok()) {
                $this->fail($workflow, $action, $run, $result->message);

                return;
            }
            // Module 11: give the website a moment, then read the public page (fresh copy).
            $delay = max(0, (int) config('seo.verification.delay_seconds', 5));
            if ($delay > 0) {
                app(Sleeper::class)->sleepMs(1000 * $delay);
            }
            $check = $verifier->verify($action);
            $observed = $check;   // what the live page showed now, before a cached page turns "failed" into "pending"
            $recheck = false;
            if ($check['status'] === 'failed') {
                if (! VerificationService::confirmedByWebsite($action, $run)) {
                    $this->fail($workflow, $action, $run, __('The change was sent, but the live page does not show it. :n', ['n' => $check['note']]), $check);

                    return;
                }
                // The website confirmed it keeps the value, so the public page is most likely a cached copy: prove it later instead of failing now.
                $check = ['status' => 'pending', 'note' => __('The website stored the change, but the public page still shows the old value (probably a cache). It is checked again automatically. :n', ['n' => $check['note']])];
                $recheck = true;
            } elseif ($check['status'] === 'inconclusive' && VerificationService::checkable($action)) {
                $recheck = true;   // the page could not be read now: try again later
            }
            $workflow->transition($action, S::Completed, null, $result->message.' '.$check['note'], [
                'completed_at' => now(), 'lock_token' => null, 'last_error' => null, 'execution_message' => $result->message,
                'verification_status' => $check['status'], 'verification_note' => $check['note'], 'verified_at' => now(),
            ], 'action.completed', ['verification' => $check['status']]);
            $run->update(['status' => 'success', 'message' => $result->message, 'verification' => $check['status'], 'finished_at' => now()]);
            // Module 11: the check just made goes to verification_checks (with its note), then the re-checks are planned. The change is applied
            // and the action completed at this point, so a problem with this bookkeeping is reported but never turns the action into "failed".
            try {
                app(VerificationService::class)->recordExecutionCheck($action, $run, $observed, $check['status'], $recheck);
            } catch (Throwable $e) {
                report($e);
            }
            $workflow->note($action, null, 'action.verified', __('Verification: :s. :n', ['s' => $check['status'], 'n' => $check['note']]), [], ['verification' => $check['status']]);
            $this->tell($action, 'completed', __('":t" was applied.', ['t' => $action->title]));
        } catch (Throwable $e) {
            report($e);
            $this->fail($workflow, $action, $run, __('The execution stopped unexpectedly: :m', ['m' => mb_substr($e->getMessage(), 0, 300)]));
        }
    }

    /** Queue-level failure (timeout, crash): the action must not stay "executing" forever. */
    public function failed(Throwable $e): void
    {
        $action = Action::query()->with('project')->find($this->actionId);
        if ($action !== null && $action->status === S::Executing) {
            $this->fail(app(ActionWorkflow::class), $action, null, __('The execution did not finish: :m', ['m' => mb_substr($e->getMessage(), 0, 300)]));
        }
    }

    /** @param array{status: string, note: string}|null $check */
    private function fail(ActionWorkflow $workflow, Action $action, ?ActionRun $run, string $message, ?array $check = null): void
    {
        try {
            $workflow->transition($action, S::Failed, null, $message, ['last_error' => $message, 'lock_token' => null] + ($check ? ['verification_status' => 'failed', 'verification_note' => $check['note'], 'verified_at' => now()] : []), 'action.failed');
        } catch (InvalidTransition) {
            // already finished by someone else
        }
        $run?->update(['status' => 'failed', 'error' => $message, 'verification' => $check['status'] ?? null, 'finished_at' => now()]);
        $this->tell($action, 'failed', __('":t" failed: :m', ['t' => $action->title, 'm' => $message]));
    }

    private function blocked(Action $action, string $message): void
    {
        if ($action->execution_message !== $message) {
            $action->forceFill(['execution_message' => $message])->save();
            ActionRun::create(['action_id' => $action->id, 'kind' => 'execute', 'status' => 'blocked', 'message' => $message, 'started_at' => now(), 'finished_at' => now()]);
        }
    }

    private function tell(Action $action, string $kind, string $message): void
    {
        $user = $action->assigned_to ? User::query()->find($action->assigned_to) : null;
        $user?->notify(new ActionNotification($action, $kind, $message));
    }
}
