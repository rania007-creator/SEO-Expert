<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\AlertType;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\Project;
use App\Models\User;
use App\Models\VerificationCheck;
use App\Models\WebsiteChangeLog;
use App\Services\Actions\ActionVerifier;
use App\Services\Actions\ActionWorkflow;
use App\Services\Monitoring\AlertRules\ActionRevertedRule;
use App\Services\Monitoring\AlertRules\VerificationFailedRule;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Proves executed changes on the live page over time (guide M11.2, M11.3). The first check runs in ExecuteActionJob right after the write.
 * When it cannot prove the change — the website confirmed it stored the value but the public page still shows the old one (cache, CDN), or
 * the page could not be read — the action is completed with verification "pending"/"inconclusive" and re-checks are planned at
 * `verification.recheck_minutes` (10 min, 1 h, 24 h). The first re-check that sees the change makes it "verified"; when the last one still
 * does not, the verification is "failed" with the reason and an alert, and the Action Center offers Re-check and Rollback.
 *
 * The daily regression guard re-reads changes completed in the last `monitoring.regression_days` days; a change that is gone again becomes
 * "reverted" with an alert. The action status itself never changes here (completed stays completed: Module 9 has no completed → failed
 * edge); only the verification fields, the run log, the history note and the audit log do.
 */
class VerificationService
{
    /** Types whose result can be read on the page (slug and body changes cannot). */
    private const UNCHECKABLE = [ActionType::UrlSlugChange, ActionType::ContentUpdate, ActionType::ManualTask];

    public function __construct(private ActionVerifier $verifier, private ActionWorkflow $workflow, private AlertEvaluator $evaluator, private AlertService $alerts) {}

    /** Module 10 change-log statuses that mean the website itself holds the approved value. */
    public const CONFIRMED_LOG_STATUSES = ['written', 'already'];

    /**
     * The website itself confirmed that it keeps the value, according to Module 10's change log of this execution run: `written` (written, then
     * read back through the website API with the new value) or `already` (the website already had it, nothing was written). Every other status
     * (pending, refused, failed, unknown, ignored), or no log at all (no website connection, another executor), is not a confirmation.
     */
    public static function confirmedByWebsite(Action $action, ?ActionRun $run): bool
    {
        $status = WebsiteChangeLog::query()->where('action_id', $action->id)->where('kind', 'execute')
            ->when($run !== null, fn ($q) => $q->where('action_run_id', $run->id))
            ->latest('id')->value('status');

        return in_array($status, self::CONFIRMED_LOG_STATUSES, true);
    }

    /**
     * The check ExecuteActionJob made right after the write, kept with the other checks of the change (its note and outcome in `result`), then the
     * planned re-checks when the change is not proven yet. Types whose result cannot be read on the page get neither.
     *
     * The two steps are independent: a failure saving the history record is reported and logged, and the re-checks are still planned. When the
     * re-checks cannot be planned either (verification_checks unavailable), nothing claims they were: the failure is reported and logged, and the
     * action's verification note says that automatic re-checks are not planned and "Re-check now" is needed. The action stays completed and its
     * verification status is not changed. Never throws.
     *
     * @param  array{status: string, note: string}  $observed  what the live page showed (ActionVerifier)
     * @return bool true when everything that was needed was saved
     */
    public function recordExecutionCheck(Action $action, ActionRun $run, array $observed, string $verification, bool $recheck): bool
    {
        if (! self::checkable($action)) {
            return true;
        }
        $ok = true;
        try {
            $now = Clock::now();
            $status = match ($observed['status']) {
                'verified' => 'verified', 'failed' => 'mismatch', default => 'unreachable',
            };
            VerificationCheck::query()->create(['action_run_id' => $run->id, 'action_id' => $action->id, 'kind' => 'execution', 'scheduled_for' => $now, 'checked_at' => $now,
                'status' => $status, 'result' => ['note' => $observed['note'], 'outcome' => $observed['status'], 'verification' => $verification]]);
        } catch (Throwable $e) {
            $ok = false;
            $this->failure('The verification check made right after the write could not be saved.', $action, $run, $e);
        }
        if (! $recheck) {
            return $ok;
        }
        try {
            $this->scheduleRechecks($action, $run);
        } catch (Throwable $e) {
            $this->failure('The automatic re-checks could not be planned; the change stays unproven until someone uses "Re-check now".', $action, $run, $e);
            $this->tellNotPlanned($action);

            return false;
        }

        return $ok;
    }

    public static function checkable(Action $action): bool
    {
        return ! in_array($action->type, self::UNCHECKABLE, true);
    }

    /**
     * Plans the re-checks of one execution run (all of them or none: one transaction). A run that already has its re-checks gets no second set,
     * so calling this again (a retried job, a repair) never duplicates them. @return int re-checks created
     */
    public function scheduleRechecks(Action $action, ActionRun $run): int
    {
        return DB::transaction(function () use ($action, $run) {
            if (VerificationCheck::query()->where('action_run_id', $run->id)->where('kind', 'recheck')->exists()) {
                return 0;
            }
            $n = 0;
            foreach ((array) config('seo.verification.recheck_minutes', [10, 60, 1440]) as $minutes) {
                VerificationCheck::query()->create(['action_run_id' => $run->id, 'action_id' => $action->id, 'kind' => 'recheck',
                    'scheduled_for' => Clock::now()->addMinutes((int) $minutes), 'status' => 'pending']);
                $n++;
            }

            return $n;
        });
    }

    private function failure(string $what, Action $action, ActionRun $run, Throwable $e): void
    {
        report($e);
        Log::error('Module 11 verification: '.$what, ['action_id' => $action->id, 'action_run_id' => $run->id, 'error' => mb_substr($e->getMessage(), 0, 500)]);
    }

    /** The note shown in the Action Center must not promise re-checks that do not exist. Best effort: the actions table is a different table. */
    private function tellNotPlanned(Action $action): void
    {
        try {
            $action->forceFill(['verification_note' => trim(__('Automatic re-checks could not be planned, so this change is not checked again by itself. Use "Re-check now" to prove it.').' '.$action->verification_note)])->save();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Runs the checks that are due (command verification:run-due, every 5 minutes). @return int checks run */
    public function runDue(int $limit = 200): int
    {
        $n = 0;
        VerificationCheck::query()->where('status', 'pending')->where('scheduled_for', '<=', Clock::now())->orderBy('scheduled_for')->limit($limit)->get()
            ->each(function (VerificationCheck $c) use (&$n) {
                $this->run($c);
                $n++;
            });

        return $n;
    }

    public function run(VerificationCheck $check): VerificationCheck
    {
        $action = Action::query()->with('project')->find($check->action_id);
        if ($action === null || $action->status !== ActionStatus::Completed || $action->rolled_back_at !== null || ! self::checkable($action)) {
            $check->markResult('cancelled', ['note' => __('The action is no longer completed or was rolled back.')]);

            return $check;
        }
        $r = $this->verifier->verify($action);
        $status = match ($r['status']) {
            'verified' => 'verified', 'failed' => 'mismatch', default => 'unreachable',
        };
        $check->markResult($status, ['note' => $r['note'], 'outcome' => $r['status']]);
        $run = ActionRun::query()->find($check->action_run_id);

        if ($status === 'verified') {
            if ($action->verification_status !== 'verified') {
                $this->proven($action, $run, $r['note'], $check);
            }
            VerificationCheck::query()->where('action_id', $action->id)->where('status', 'pending')->where('id', '!=', $check->id)->get()
                ->each(fn (VerificationCheck $c) => $c->markResult('cancelled', ['note' => __('Not needed: the change was proven.')]));

            return $check;
        }
        if ($status === 'unreachable') {
            if (! $this->pendingRechecks($action) && $action->verification_status === 'pending') {
                $this->conclude($action, $run, $check, 'inconclusive', __('The page could not be read during the re-checks: :n', ['n' => $r['note']]), 'action.verification_inconclusive');
            }

            return $check;
        }
        // mismatch: was it proven before (a revert) or never (still not visible)?
        if (in_array($action->verification_status, ['verified', 'reverted'], true)) {
            if ($action->verification_status === 'verified') {
                $this->conclude($action, $run, $check, 'reverted', __('Checked :d: the live page no longer shows the change. :n', ['d' => Clock::now()->toDateString(), 'n' => $r['note']]), 'action.reverted');
                $this->evaluator->evaluate($action->project, [ActionRevertedRule::class]);
            }
        } elseif (! $this->pendingRechecks($action) && $action->verification_status !== 'failed') {
            $this->conclude($action, $run, $check, 'failed', __('After the re-checks the live page still does not show the change. :n', ['n' => $r['note']]), 'action.verification_failed');
            $this->evaluator->evaluate($action->project, [VerificationFailedRule::class]);
        }

        return $check;
    }

    /** "Re-check now" (a person, manager and above): one immediate check. */
    public function recheckNow(Action $action, User $by): ?VerificationCheck
    {
        $run = $this->lastRun($action);
        if ($run === null || $action->status !== ActionStatus::Completed || $action->rolled_back_at !== null || ! self::checkable($action)) {
            return null;
        }
        $check = VerificationCheck::query()->create(['action_run_id' => $run->id, 'action_id' => $action->id, 'kind' => 'manual', 'scheduled_for' => Clock::now(), 'status' => 'pending']);
        $this->workflow->note($action, $by, 'action.recheck_requested', __('Live page re-check requested.'));
        $check = $this->run($check);
        // A person looked: a still-missing change is concluded now instead of waiting for the planned re-checks.
        if ($check->status === 'mismatch' && $action->fresh()?->verification_status === 'pending') {
            VerificationCheck::query()->where('action_id', $action->id)->where('status', 'pending')->get()->each(fn (VerificationCheck $c) => $c->markResult('cancelled', ['note' => __('Replaced by a manual re-check.')]));
            $this->run(VerificationCheck::query()->create(['action_run_id' => $run->id, 'action_id' => $action->id, 'kind' => 'manual', 'scheduled_for' => Clock::now(), 'status' => 'pending']));
        }

        return $check->fresh();
    }

    /** Daily regression guard for one project. @return int checks run */
    public function guard(Project $project): int
    {
        $n = 0;
        Action::query()->with('project')->where('project_id', $project->id)->where('status', ActionStatus::Completed->value)->whereNull('rolled_back_at')
            ->whereIn('verification_status', ['verified', 'reverted'])->where('completed_at', '>=', Clock::now()->subDays((int) config('seo.monitoring.regression_days', 30)))
            ->orderBy('id')->limit(500)->get()
            ->each(function (Action $a) use (&$n) {
                $run = $this->lastRun($a);
                if ($run === null || ! self::checkable($a)) {
                    return;
                }
                $this->run(VerificationCheck::query()->create(['action_run_id' => $run->id, 'action_id' => $a->id, 'kind' => 'regression', 'scheduled_for' => Clock::now(), 'status' => 'pending']));
                $n++;
            });

        return $n;
    }

    private function proven(Action $action, ?ActionRun $run, string $note, VerificationCheck $check): void
    {
        $was = $action->verification_status;
        $action->forceFill(['verification_status' => 'verified', 'verification_note' => $note, 'verified_at' => Clock::now()])->save();
        $run?->update(['verification' => 'verified']);
        $this->remember($check, 'verified', $was);
        $this->workflow->note($action, null, 'action.verified', __('Verification: verified. :n', ['n' => $note]), ['verification' => $was], ['verification' => 'verified']);
        $this->alerts->resolveCause($action->project, AlertType::VerificationFailed, 'action:'.$action->id);
        $this->alerts->resolveCause($action->project, AlertType::ActionReverted, 'action:'.$action->id);
    }

    private function conclude(Action $action, ?ActionRun $run, VerificationCheck $check, string $status, string $note, string $event): void
    {
        $was = $action->verification_status;
        $action->forceFill(['verification_status' => $status, 'verification_note' => $note, 'verified_at' => Clock::now()])->save();
        $run?->update(['verification' => $status]);
        $this->remember($check, $status, $was, $note);
        $this->workflow->note($action, null, $event, $note, ['verification' => $was], ['verification' => $status]);
    }

    /** The verification change this check caused, kept in its `result` (action_runs has only the `verification` value). */
    private function remember(VerificationCheck $check, string $verification, ?string $previous, ?string $note = null): void
    {
        $check->forceFill(['result' => array_filter(['verification' => $verification, 'previous_verification' => $previous, 'conclusion' => $note], fn ($v) => $v !== null) + (array) $check->result])->save();
    }

    private function pendingRechecks(Action $action): bool
    {
        return VerificationCheck::query()->where('action_id', $action->id)->where('status', 'pending')->exists();
    }

    private function lastRun(Action $action): ?ActionRun
    {
        return ActionRun::query()->where('action_id', $action->id)->where('kind', 'execute')->where('status', 'success')->latest('id')->first();
    }
}
