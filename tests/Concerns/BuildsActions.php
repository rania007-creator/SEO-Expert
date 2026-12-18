<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Contracts\ExecutionContract;
use App\Enums\ActionStatus as S;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\Project;
use App\Models\User;
use App\Services\Actions\ActionWorkflow;
use App\Services\Actions\ExecutionResult;

/** Actions written through the real workflow, for the Module 9 tests. */
trait BuildsActions
{
    /** Creates an action and walks it to $status through the workflow (so history and audit rows exist). */
    protected function makeAction(Project $project, S $status = S::PendingApproval, array $attrs = [], ?User $manager = null): Action
    {
        $type = $attrs['type'] ?? ActionType::MetaTitleUpdate->value;
        $a = app(ActionWorkflow::class)->create($attrs + [
            'project_id' => $project->id, 'type' => $type, 'risk_level' => (string) config('seo.actions.risk')[$type], 'priority' => 'high', 'title' => 'Shorten the title',
            'target_ref' => 'https://'.$project->domain.'/products/a', 'element' => '<title>', 'current_value' => 'Old title', 'current_known' => true, 'proposed_value' => 'New title for A', 'reason' => 'Too long.',
            'evidence' => ['Audit rule TITLE_TOO_LONG'], 'idempotency_key' => sha1(uniqid('', true)),
        ]);
        $manager ??= $project->owner;
        $w = app(ActionWorkflow::class);
        $path = match ($status) {
            S::Recommended => [], S::PendingApproval => [S::PendingApproval], S::Approved => [S::PendingApproval, S::Approved], S::Scheduled => [S::PendingApproval, S::Approved, S::Scheduled],
            S::Executing => [S::PendingApproval, S::Approved, S::Executing], S::Completed => [S::PendingApproval, S::Approved, S::Executing, S::Completed],
            S::Failed => [S::PendingApproval, S::Approved, S::Executing, S::Failed], S::Rejected => [S::PendingApproval, S::Rejected], default => [],
        };
        foreach ($path as $to) {
            $set = match ($to) {
                S::Approved => ['approved_by' => $manager->id, 'approved_at' => now(), 'approved_value_hash' => Action::hashValue($a->effectiveValue())],
                S::Scheduled => ['scheduled_for' => now()->addDay()], S::Executing => ['executed_at' => now(), 'attempts' => 1], default => [],
            };
            $by = in_array($to, [S::Executing, S::Completed, S::Failed], true) ? null : $manager;
            $w->transition($a, $to, $by, null, $set);
        }

        return $a->fresh();
    }

    /** An executor that can really apply actions, with a scripted outcome. */
    protected function fakeExecutor(string $outcome = 'success', bool $available = true): object
    {
        $fake = new class($outcome, $available) implements ExecutionContract
        {
            public int $calls = 0;

            public function __construct(public string $outcome, public bool $available) {}

            public function available(Action $action): bool
            {
                return $this->available;
            }

            public function execute(Action $action): ExecutionResult
            {
                $this->calls++;

                return match ($this->outcome) {
                    'success' => ExecutionResult::success('Applied through the fake site.'),
                    'failure' => ExecutionResult::failure('The website refused the change (401).'),
                    'throw' => throw new \RuntimeException('connection reset'),
                    default => ExecutionResult::blocked('nope'),
                };
            }

            public function rollback(Action $action): ExecutionResult
            {
                return ExecutionResult::success('Rolled back.');
            }
        };
        app()->instance(ExecutionContract::class, $fake);

        return $fake;
    }
}
