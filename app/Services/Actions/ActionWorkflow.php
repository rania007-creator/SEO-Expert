<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Enums\ActionStatus as S;
use App\Models\Action;
use App\Models\ActionStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * The single place that changes `actions.status` (guide M9.2, state machine of §6.3). Every change validates the edge and the role, takes a row lock
 * so two simultaneous decisions cannot both win, and writes the history row and the audit event in the same transaction.
 */
class ActionWorkflow
{
    /** Role needed per edge: null = only the system (jobs, scheduler) may move it; otherwise the project ability of the acting user. */
    private const EDGES = [
        'detected>recommended' => null,
        'recommended>pending_approval' => 'edit',
        'recommended>completed' => 'edit',            // manual tasks only
        'pending_approval>approved' => 'approve',
        'pending_approval>rejected' => 'approve',
        'pending_approval>completed' => 'edit',       // manual tasks only
        'approved>scheduled' => 'approve',
        'approved>executing' => null,
        'approved>rejected' => 'approve',
        'approved>pending_approval' => 'edit',        // an edit cancels the approval
        'approved>completed' => 'edit',               // manual tasks only
        'scheduled>executing' => null,
        'scheduled>approved' => 'approve',            // unschedule
        'scheduled>rejected' => 'approve',
        'scheduled>pending_approval' => 'edit',       // an edit cancels the approval
        'executing>completed' => null,
        'executing>failed' => null,
        'failed>approved' => 'approve',               // retry
        'rejected>pending_approval' => 'approve',     // reopen
    ];

    /** Audit event written for a change (the more specific decision events are written by ApprovalService). */
    private const EVENTS = [
        'recommended' => 'action.created', 'pending_approval' => 'action.submitted', 'approved' => 'action.approved', 'rejected' => 'action.rejected', 'scheduled' => 'action.scheduled',
        'executing' => 'action.execution_started', 'completed' => 'action.completed', 'failed' => 'action.failed',
    ];

    public function __construct(private AuditLogger $audit) {}

    public static function allows(S $from, S $to): bool
    {
        return array_key_exists($from->value.'>'.$to->value, self::EDGES);
    }

    /** Creates an action (status `detected`, as the guide's path starts there) and moves it to `recommended` in one transaction. @param array<string, mixed> $attributes */
    public function create(array $attributes, ?User $by = null): Action
    {
        return DB::transaction(function () use ($attributes, $by) {
            $action = new Action($attributes);
            $action->forceFill(['status' => S::Detected->value, 'risk_level' => $attributes['risk_level'], 'detected_at' => $attributes['detected_at'] ?? now(), 'attempts' => 0])->save();
            ActionStatusHistory::create(['action_id' => $action->id, 'from_status' => null, 'to_status' => S::Detected->value, 'user_id' => $by?->id, 'note' => null, 'created_at' => $attributes['detected_at'] ?? now()]);   // the timeline starts at the real detection time

            return $this->transition($action, S::Recommended, null, null, ['recommended_at' => now()], 'action.created');   // a system step; the audit row still names the signed-in user
        });
    }

    /**
     * @param  array<string, mixed>  $set  other columns written together with the status (approved_by, scheduled_for, ...); `status` cannot be passed here
     * @param  array<string, mixed>  $context  extra audit context
     * @param  ?callable(Action): void  $guard  precondition checked on the locked, fresh row (throws InvalidTransition)
     */
    public function transition(Action $action, S $to, ?User $by, ?string $note = null, array $set = [], ?string $event = null, array $context = [], ?callable $guard = null): Action
    {
        unset($set['status']);

        return DB::transaction(function () use ($action, $to, $by, $note, $set, $event, $context, $guard) {
            /** @var Action $fresh */
            $fresh = Action::query()->whereKey($action->id)->lockForUpdate()->firstOrFail();
            $from = $fresh->status;
            $edge = $from->value.'>'.$to->value;
            if (! array_key_exists($edge, self::EDGES)) {
                throw new InvalidTransition(__('This action is :from, so it cannot become :to. Someone else may have changed it: reload the page.', ['from' => strtolower($from->label()), 'to' => strtolower($to->label())]));
            }
            $ability = self::EDGES[$edge];
            if ($ability === null && $by !== null) {
                throw new InvalidTransition(__('Only the system can make this change.'), 403);
            }
            if ($ability !== null && $by === null && $edge !== 'recommended>pending_approval') {
                throw new InvalidTransition(__('A person with the right role must make this change.'), 403);
            }
            if ($ability !== null && $by !== null && ! $by->can($ability, $fresh->project)) {
                throw new InvalidTransition(__('Your role in this project does not allow this change.'), 403);
            }
            if (in_array($to, [S::Completed], true) && $from !== S::Executing && ! $fresh->isManual()) {
                throw new InvalidTransition(__('Only a manual task can be marked as completed by hand.'));
            }
            if ($guard !== null) {
                $guard($fresh);
            }
            $fresh->forceFill($set)->forceFill(['status' => $to->value])->save();
            ActionStatusHistory::create(['action_id' => $fresh->id, 'from_status' => $from->value, 'to_status' => $to->value, 'user_id' => $by?->id, 'note' => $note]);
            $this->audit->log($event ?? self::EVENTS[$to->value] ?? 'action.status_changed', $fresh->project, ['status' => $from->value], ['status' => $to->value],
                $context + array_filter(['note' => $note, 'action_type' => $fresh->type->value, 'risk' => $fresh->risk_level, 'approval_status' => $this->approvalOf($to), 'execution_status' => $this->executionOf($to)], fn ($v) => $v !== null), $fresh, $by);
            $action->setRawAttributes($fresh->getAttributes(), true);
            if ($to === S::PendingApproval) {
                app(ActionNotifier::class)->pendingApproval($fresh, $by);
            }

            return $action;
        });
    }

    /** Records something that happened without a status change (an edit, an assignment): history row plus audit event, same transaction. @param array<string, mixed> $old @param array<string, mixed> $new */
    public function note(Action $action, ?User $by, string $event, string $note, array $old = [], array $new = []): void
    {
        DB::transaction(function () use ($action, $by, $event, $note, $old, $new) {
            ActionStatusHistory::create(['action_id' => $action->id, 'from_status' => $action->status->value, 'to_status' => $action->status->value, 'user_id' => $by?->id, 'note' => $note]);
            $this->audit->log($event, $action->project, $old, $new, ['note' => $note, 'action_type' => $action->type->value], $action, $by);
        });
    }

    private function approvalOf(S $to): ?string
    {
        return match ($to) {
            S::Approved => 'approved', S::Rejected => 'rejected', S::PendingApproval => 'pending', default => null
        };
    }

    private function executionOf(S $to): ?string
    {
        return match ($to) {
            S::Executing => 'executing', S::Completed => 'completed', S::Failed => 'failed', default => null
        };
    }
}
