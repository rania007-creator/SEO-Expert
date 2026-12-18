<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Contracts\ExecutionContract;
use App\Enums\ActionStatus as S;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Models\ActionComment;
use App\Models\Project;
use App\Models\Recommendation;
use App\Models\User;
use App\Notifications\ActionNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Every decision on an action (guide M9.4/M9.5): submit, approve (with the second confirmation for high risk), reject, edit, schedule, assign, comment,
 * complete by hand, reopen, retry. Status changes go through ActionWorkflow; this class adds the rules of each decision and dispatches the job.
 */
class ApprovalService
{
    public const CONFIRM_PHRASE = 'CONFIRM';

    public const TOKEN_MINUTES = 10;

    public function __construct(private ActionWorkflow $workflow, private ExecutionContract $executor, private AuditLogger $audit) {}

    public function submit(Action $action, User $by): Action
    {
        $this->requireExecutable($action);
        $this->requireValue($action);

        return $this->workflow->transition($action, S::PendingApproval, $by, __('Sent for approval'), [], 'action.submitted');
    }

    /**
     * Step one of a high-risk approval: the server issues a one-time token (valid 10 minutes, bound to this action and user) and the warnings to show.
     *
     * @return array{token: string, expires_at: string, warnings: list<string>}
     */
    public function requestConfirmation(Action $action, User $by): array
    {
        if ($action->risk_level !== 'high') {
            throw new InvalidTransition(__('This action is not high risk: no confirmation is needed.'), 422);
        }
        if (! $by->can('approve', $action->project)) {
            throw new InvalidTransition(__('Your role in this project does not allow this change.'), 403);
        }
        if ($action->status !== S::PendingApproval) {
            throw new InvalidTransition(__('Only an action that waits for approval can be confirmed.'));
        }
        $this->requireValue($action);
        $token = Str::random(40);
        $expires = now()->addMinutes(self::TOKEN_MINUTES);
        $action->forceFill(['confirmation_hash' => hash('sha256', $token), 'confirmation_user_id' => $by->id, 'confirmation_expires_at' => $expires])->save();

        return ['token' => $token, 'expires_at' => $expires->toIso8601ZuluString(), 'warnings' => [
            __('This change can alter what search engines and visitors see.'), __('It is applied exactly as shown, and the previous value is kept for rollback.'), __('Type :p to confirm.', ['p' => self::CONFIRM_PHRASE]),
        ]];
    }

    public function approve(Action $action, User $by, ?string $token = null, ?string $phrase = null, ?string $comment = null): Action
    {
        $this->requireExecutable($action);
        $this->requireValue($action);
        $this->requireRecommendationOpen($action);
        $high = $action->risk_level === 'high';
        $confirmed = false;
        $guard = function (Action $fresh) use ($high, $by, $token, $phrase, &$confirmed) {
            if (! $high) {
                return;
            }
            if (trim((string) $phrase) !== self::CONFIRM_PHRASE) {
                throw new InvalidTransition(__('Type :p exactly to approve a high-risk change.', ['p' => self::CONFIRM_PHRASE]), 422);
            }
            $ok = $token !== null && $token !== '' && $fresh->confirmation_hash !== null && hash_equals($fresh->confirmation_hash, hash('sha256', $token))
                && (int) $fresh->confirmation_user_id === $by->id && $fresh->confirmation_expires_at !== null && $fresh->confirmation_expires_at->isFuture();
            if (! $ok) {
                throw new InvalidTransition(__('The confirmation expired or does not match. Open the approval again to get a new one.'), 422);
            }
            $fresh->forceFill(['confirmation_hash' => null, 'confirmation_user_id' => null, 'confirmation_expires_at' => null])->save();   // one time only
            $confirmed = true;
        };
        $set = ['approved_by' => $by->id, 'approved_at' => now(), 'approved_value_hash' => Action::hashValue($action->effectiveValue()), 'last_error' => null, 'execution_message' => null];
        $note = $comment !== null && trim($comment) !== '' ? trim($comment) : null;
        $this->workflow->transition($action, S::Approved, $by, $note, $set + ($high ? ['confirmed_high_risk_at' => now(), 'confirmed_by' => $by->id] : []), 'action.approved', [], $guard);
        if ($confirmed) {
            $this->audit->logSafely('action.high_risk_confirmed', $action->project, [], ['confirmed_by' => $by->id], ['action_type' => $action->type->value], $action, $by);
        }
        $this->notifyAssignee($action, $by, 'approved', __('":t" was approved.', ['t' => $action->title]));

        return $this->dispatchOrExplain($action);
    }

    /** Low-risk, pending, non-manual actions only: high risk can never be approved in bulk. @param list<int> $ids @return array{approved: list<int>, skipped: array<int, string>} */
    public function bulkApprove(Project $project, array $ids, User $by): array
    {
        $out = ['approved' => [], 'skipped' => []];
        foreach (Action::query()->where('project_id', $project->id)->whereIn('id', $ids)->orderBy('id')->get() as $a) {
            if ($a->risk_level !== 'low' || $a->isManual() || $a->status !== S::PendingApproval) {
                $out['skipped'][$a->id] = $a->risk_level === 'high' ? __('High-risk actions cannot be approved in bulk.') : __('Only low-risk actions that wait for approval can be approved in bulk.');

                continue;
            }
            try {
                $this->approve($a, $by, null, null, __('Bulk approved (low risk)'));
                $out['approved'][] = $a->id;
            } catch (InvalidTransition $e) {
                $out['skipped'][$a->id] = $e->getMessage();
            }
        }

        return $out;
    }

    public function reject(Action $action, User $by, string $reason): Action
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidTransition(__('Give a reason of at least 5 characters.'), 422);
        }
        $wasScheduled = $action->status === S::Scheduled;
        $this->workflow->transition($action, S::Rejected, $by, $reason, ['rejected_reason' => $reason, 'scheduled_for' => null, 'approved_by' => null, 'approved_at' => null, 'approved_value_hash' => null,
            'confirmed_high_risk_at' => null, 'confirmed_by' => null, 'confirmation_hash' => null, 'execution_message' => null], 'action.rejected', $wasScheduled ? ['was_scheduled' => true] : []);
        $this->notifyAssignee($action, $by, 'rejected', __('":t" was rejected.', ['t' => $action->title]));

        return $action;
    }

    public function edit(Action $action, User $by, string $value): Action
    {
        $value = trim($value);
        if (! $by->can('edit', $action->project)) {
            throw new InvalidTransition(__('Your role in this project does not allow this change.'), 403);
        }
        if (! in_array($action->status, [S::Recommended, S::PendingApproval, S::Approved, S::Scheduled], true)) {
            throw new InvalidTransition(__('An action in this status can no longer be edited.'));
        }
        if ($action->type->value !== 'page_delete' && $value === '' && ! $action->isManual()) {
            throw new InvalidTransition(__('The proposed value cannot be empty.'), 422);
        }
        if (($err = ValueRules::check($action->type, $value)) !== null) {
            throw new InvalidTransition($err, 422);
        }
        if ($value === (string) $action->effectiveValue()) {
            throw new InvalidTransition(__('Nothing changed.'), 422);
        }
        $old = (string) $action->effectiveValue();
        $reset = in_array($action->status, [S::Approved, S::Scheduled], true);
        if ($reset) {
            // The approval was for the old value: it no longer applies and a new decision is needed.
            $this->workflow->transition($action, S::PendingApproval, $by, __('Edited after approval: the approval no longer applies and a new decision is needed.'),
                ['edited_value' => $value, 'value_source' => 'person', 'value_note' => __('Edited by a person.'), 'scheduled_for' => null, 'approved_by' => null, 'approved_at' => null, 'approved_value_hash' => null, 'confirmed_high_risk_at' => null, 'confirmed_by' => null, 'confirmation_hash' => null, 'execution_message' => null],
                'action.edited', ['old_value' => $old, 'new_value' => $value, 'approval_reset' => true]);
        } else {
            $action->forceFill(['edited_value' => $value, 'value_source' => 'person', 'value_note' => __('Edited by a person.'), 'confirmation_hash' => null])->save();
            $this->workflow->note($action, $by, 'action.edited', __('Proposed value edited'), ['proposed_value' => $old], ['proposed_value' => $value]);
        }

        return $action;
    }

    public function schedule(Action $action, User $by, string $when): Action
    {
        try {
            $at = Carbon::parse($when)->utc();
        } catch (\Throwable) {
            throw new InvalidTransition(__('Pick a date and time.'), 422);
        }
        $max = (int) config('seo.actions.max_schedule_days', 90);
        if ($at->lte(now())) {
            throw new InvalidTransition(__('Pick a time in the future.'), 422);
        }
        if ($at->gt(now()->addDays($max))) {
            throw new InvalidTransition(__('The latest allowed date is :n days from now.', ['n' => $max]), 422);
        }
        $this->requireExecutable($action);

        return $this->workflow->transition($action, S::Scheduled, $by, __('Scheduled for :t UTC', ['t' => $at->format('Y-m-d H:i')]), ['scheduled_for' => $at]);
    }

    public function unschedule(Action $action, User $by): Action
    {
        return $this->workflow->transition($action, S::Approved, $by, __('Schedule removed'), ['scheduled_for' => null], 'action.unscheduled');
    }

    public function assign(Action $action, User $by, ?int $userId): Action
    {
        if (! $by->can('edit', $action->project)) {
            throw new InvalidTransition(__('Your role in this project does not allow this change.'), 403);
        }
        if (in_array($action->status, [S::Completed, S::Rejected], true)) {
            throw new InvalidTransition(__('An action in this status can no longer be assigned.'));
        }
        $assignee = null;
        if ($userId !== null) {
            $assignee = User::query()->whereKey($userId)->whereHas('projects', fn ($q) => $q->where('projects.id', $action->project_id))->first();
            if ($assignee === null) {
                throw new InvalidTransition(__('Choose a member of this project.'), 422);
            }
        }
        $old = $action->assigned_to;
        $action->forceFill(['assigned_to' => $assignee?->id])->save();
        $this->workflow->note($action, $by, 'action.assigned', $assignee ? __('Assigned to :n', ['n' => $assignee->name]) : __('Assignee removed'), ['assigned_to' => $old], ['assigned_to' => $assignee?->id]);
        if ($assignee !== null && $assignee->id !== $by->id) {
            $assignee->notify(new ActionNotification($action, 'assigned', __(':u assigned you ":t".', ['u' => $by->name, 't' => $action->title])));
        }

        return $action;
    }

    public function comment(Action $action, User $by, string $body): ActionComment
    {
        $body = trim($body);
        if (! $by->can('edit', $action->project)) {
            throw new InvalidTransition(__('Viewers cannot comment.'), 403);
        }
        if (mb_strlen($body) < 2 || mb_strlen($body) > 1000) {
            throw new InvalidTransition(__('Write a comment of 2 to 1,000 characters.'), 422);
        }
        $c = ActionComment::create(['action_id' => $action->id, 'user_id' => $by->id, 'body' => $body]);
        $this->audit->logSafely('action.commented', $action->project, [], ['comment_id' => $c->id], [], $action, $by);

        return $c;
    }

    /** A manual task has no execution: a person does the work and records it (guide M9.4). */
    public function completeManually(Action $action, User $by, string $note): Action
    {
        $note = trim($note);
        if (! $action->isManual()) {
            throw new InvalidTransition(__('Only a manual task can be marked as completed by hand.'));
        }
        if (mb_strlen($note) < 3) {
            throw new InvalidTransition(__('Add a short note about what was done.'), 422);
        }

        return $this->workflow->transition($action, S::Completed, $by, $note, ['completed_at' => now(), 'scheduled_for' => null], 'action.completed_manually');
    }

    public function reopen(Action $action, User $by): Action
    {
        return $this->workflow->transition($action, S::PendingApproval, $by, __('Reopened'), ['rejected_reason' => null], 'action.reopened');
    }

    public function retry(Action $action, User $by): Action
    {
        $max = (int) config('seo.actions.max_attempts', 3);
        $this->workflow->transition($action, S::Approved, $by, __('Retry requested'), ['last_error' => null, 'execution_message' => null, 'verification_status' => null, 'verification_note' => null, 'verified_at' => null], 'action.retried', [],
            function (Action $fresh) use ($max) {
                if ($fresh->attempts >= $max) {
                    throw new InvalidTransition(__('The limit of :n attempts was reached.', ['n' => $max]), 422);
                }
            });

        return $this->dispatchOrExplain($action);
    }

    /** "Approve & run": queue the job when a real executor is available, otherwise record why nothing runs. */
    public function dispatchOrExplain(Action $action): Action
    {
        if ($action->isManual() || $action->status !== S::Approved) {
            return $action;
        }
        if ($this->executor->available($action)) {
            ExecuteActionJob::dispatch($action->id)->onQueue('execution');
        } else {
            $action->forceFill(['execution_message' => __(PendingIntegrationExecutor::MESSAGE)])->save();
        }

        return $action;
    }

    private function requireExecutable(Action $action): void
    {
        if ($action->isManual()) {
            throw new InvalidTransition(__('A manual task is not approved: do the work and mark it as completed.'), 422);
        }
    }

    private function requireValue(Action $action): void
    {
        if (($err = ValueRules::check($action->type, $action->effectiveValue())) !== null) {
            throw new InvalidTransition($err, 422);
        }
    }

    private function requireRecommendationOpen(Action $action): void
    {
        if ($action->recommendation_id !== null && Recommendation::query()->whereKey($action->recommendation_id)->where('status', 'dismissed')->exists()) {
            throw new InvalidTransition(__('The recommendation behind this action was dismissed. Reopen it in the AI Assistant first.'), 422);
        }
    }

    private function notifyAssignee(Action $action, User $by, string $kind, string $message): void
    {
        $fresh = Action::query()->find($action->id);
        $user = $fresh?->assigned_to ? User::query()->find($fresh->assigned_to) : null;
        if ($user !== null && $user->id !== $by->id) {
            $user->notify(new ActionNotification($action, $kind, $message));
        }
    }
}
