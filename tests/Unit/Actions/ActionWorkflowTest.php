<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Enums\ActionStatus as S;
use App\Enums\Role;
use App\Models\Action;
use App\Models\ActionStatusHistory;
use App\Models\AuditLog;
use App\Services\Actions\ActionWorkflow;
use App\Services\Actions\InvalidTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActions;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** The state machine of guide section 6.3: every edge, role gating, history and audit rows, locking. */
class ActionWorkflowTest extends TestCase
{
    use BuildsActions, CreatesProjects, RefreshDatabase;

    private const VALID = ['detected>recommended', 'recommended>pending_approval', 'recommended>completed', 'pending_approval>approved', 'pending_approval>rejected', 'pending_approval>completed',
        'approved>scheduled', 'approved>executing', 'approved>rejected', 'approved>pending_approval', 'approved>completed', 'scheduled>executing', 'scheduled>approved', 'scheduled>rejected',
        'scheduled>pending_approval', 'executing>completed', 'executing>failed', 'failed>approved', 'rejected>pending_approval'];

    public function test_every_pair_of_statuses_is_allowed_exactly_when_the_guide_says_so(): void
    {
        foreach (S::cases() as $from) {
            foreach (S::cases() as $to) {
                $this->assertSame(in_array($from->value.'>'.$to->value, self::VALID, true), ActionWorkflow::allows($from, $to), "{$from->value} > {$to->value}");
            }
        }
    }

    public function test_invalid_transition_throws_and_changes_nothing(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::PendingApproval);

        try {
            app(ActionWorkflow::class)->transition($a, S::Completed, $project->owner);
            $this->fail('expected InvalidTransition');
        } catch (InvalidTransition $e) {
            $this->assertSame(409, $e->httpStatus);
        }
        $this->assertSame(S::PendingApproval, $a->fresh()->status);
    }

    public function test_a_transition_writes_history_and_an_audit_row(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::PendingApproval);
        app(ActionWorkflow::class)->transition($a, S::Approved, $project->owner, 'ok', ['approved_by' => $project->owner->id]);

        $h = ActionStatusHistory::query()->where('action_id', $a->id)->orderByDesc('id')->first();
        $this->assertSame(['pending_approval', 'approved', 'ok', $project->owner->id], [$h->from_status, $h->to_status, $h->note, $h->user_id]);
        $log = AuditLog::query()->where('event', 'action.approved')->where('subject_id', $a->id)->firstOrFail();
        $this->assertSame($project->id, $log->project_id);
        $this->assertSame('approved', $log->new_values['status']);
    }

    public function test_creation_records_detected_then_recommended(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::Recommended);

        $this->assertSame(['detected', 'recommended'], ActionStatusHistory::query()->where('action_id', $a->id)->orderBy('id')->pluck('to_status')->all());
        $this->assertNotNull($a->detected_at);
        $this->assertNotNull($a->recommended_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'action.created', 'subject_id' => $a->id]);
    }

    public function test_roles_are_checked_per_edge(): void
    {
        $project = $this->createProject();
        $w = app(ActionWorkflow::class);
        $a = $this->makeAction($project, S::PendingApproval);

        foreach ([Role::Viewer, Role::Editor] as $role) {
            $this->assertForbidden(fn () => $w->transition($a->fresh(), S::Approved, $this->userWithRole($project, $role)));
        }
        // Editors may send for approval, nobody but the system may start an execution.
        $r = $this->makeAction($project, S::Recommended);
        $w->transition($r, S::PendingApproval, $this->userWithRole($project, Role::Editor));
        $this->assertSame(S::PendingApproval, $r->fresh()->status);
        $ap = $this->makeAction($project, S::Approved);
        $this->assertForbidden(fn () => $w->transition($ap, S::Executing, $project->owner));
        // The system cannot make a decision on behalf of a person.
        $this->assertForbidden(fn () => $w->transition($a->fresh(), S::Approved, null));
    }

    public function test_a_stale_copy_cannot_win_a_second_decision(): void
    {
        $project = $this->createProject();
        $w = app(ActionWorkflow::class);
        $first = $this->makeAction($project, S::PendingApproval);
        $second = Action::query()->find($first->id);   // the second manager's copy, loaded before the first decision

        $w->transition($first, S::Approved, $project->owner);
        $this->expectException(InvalidTransition::class);
        $w->transition($second, S::Approved, $project->owner);   // the second approval finds it already approved
    }

    public function test_only_a_manual_task_can_be_completed_by_hand(): void
    {
        $project = $this->createProject();
        $w = app(ActionWorkflow::class);
        $this->expectException(InvalidTransition::class);
        $w->transition($this->makeAction($project, S::Recommended), S::Completed, $project->owner, 'done');
    }

    public function test_status_cannot_be_smuggled_in_through_the_set_array_or_mass_assignment(): void
    {
        $project = $this->createProject();
        $a = $this->makeAction($project, S::PendingApproval);
        app(ActionWorkflow::class)->transition($a, S::Rejected, $project->owner, 'no', ['status' => 'completed', 'rejected_reason' => 'no']);
        $this->assertSame(S::Rejected, $a->fresh()->status);

        $a->fill(['status' => 'completed', 'risk_level' => 'low', 'approved_by' => 1])->save();
        $this->assertSame(S::Rejected, $a->fresh()->status);
    }

    private function assertForbidden(callable $fn): void
    {
        try {
            $fn();
            $this->fail('expected a forbidden InvalidTransition');
        } catch (InvalidTransition $e) {
            $this->assertSame(403, $e->httpStatus);
        }
    }

    public function test_the_model_factory_builds_actions_in_every_status_through_the_workflow(): void
    {
        $project = $this->createProject();
        foreach (array_filter(S::cases(), fn (S $s) => $s !== S::Detected) as $status) {   // `detected` is only the first history row: creation moves on at once
            $a = Action::factory()->status($status)->create(['project_id' => $project->id]);
            $this->assertSame($status, $a->status, $status->value);
            $this->assertGreaterThan(0, ActionStatusHistory::query()->where('action_id', $a->id)->count());
        }
    }
}
