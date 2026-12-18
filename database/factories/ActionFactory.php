<?php

namespace Database\Factories;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\Project;
use App\Services\Actions\ActionWorkflow;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Actions for tests. `status` is written only by ActionWorkflow, so the factory builds the row through it: the state methods walk the action along
 * the legal path (history and audit rows included) instead of writing the column.
 *
 * @extends Factory<Action>
 */
class ActionFactory extends Factory
{
    protected $model = Action::class;

    private ActionStatus $target = ActionStatus::PendingApproval;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(), 'type' => ActionType::MetaTitleUpdate->value, 'priority' => 'medium', 'title' => fake()->sentence(5), 'element' => '<title>',
            'current_value' => 'Old title', 'current_known' => true, 'proposed_value' => 'A better title', 'reason' => 'The title is too long.', 'evidence' => ['Audit rule TITLE_TOO_LONG'], 'idempotency_key' => sha1(fake()->unique()->uuid()),
        ];
    }

    public function status(ActionStatus $status): static
    {
        $clone = clone $this;
        $clone->target = $status;

        return $clone;
    }

    public function configure(): static
    {
        return $this;
    }

    /** Creates the action through the workflow and moves it to the requested status. @param array<string, mixed> $attributes */
    public function create($attributes = [], ?Model $parent = null)
    {
        $attrs = $this->getRawAttributes($parent);
        $attrs = array_merge($attrs, $attributes);
        $type = ActionType::from($attrs['type']);
        $attrs['risk_level'] = (string) config('seo.actions.risk')[$type->value];
        $workflow = app(ActionWorkflow::class);
        $action = $workflow->create($attrs);
        $project = $action->project;
        $path = match ($this->target) {
            ActionStatus::Recommended, ActionStatus::Detected => [],
            ActionStatus::PendingApproval => [ActionStatus::PendingApproval],
            ActionStatus::Rejected => [ActionStatus::PendingApproval, ActionStatus::Rejected],
            ActionStatus::Approved => [ActionStatus::PendingApproval, ActionStatus::Approved],
            ActionStatus::Scheduled => [ActionStatus::PendingApproval, ActionStatus::Approved, ActionStatus::Scheduled],
            ActionStatus::Executing => [ActionStatus::PendingApproval, ActionStatus::Approved, ActionStatus::Executing],
            ActionStatus::Completed => [ActionStatus::PendingApproval, ActionStatus::Approved, ActionStatus::Executing, ActionStatus::Completed],
            ActionStatus::Failed => [ActionStatus::PendingApproval, ActionStatus::Approved, ActionStatus::Executing, ActionStatus::Failed],
        };
        foreach ($path as $to) {
            $set = match ($to) {
                ActionStatus::Approved => ['approved_by' => $project->owner_id, 'approved_at' => now(), 'approved_value_hash' => Action::hashValue($action->effectiveValue())],
                ActionStatus::Scheduled => ['scheduled_for' => now()->addDay()],
                ActionStatus::Executing => ['executed_at' => now(), 'attempts' => 1],
                default => [],
            };
            $by = in_array($to, [ActionStatus::Executing, ActionStatus::Completed, ActionStatus::Failed], true) ? null : $project->owner;
            $workflow->transition($action, $to, $by, null, $set);
        }

        return $action->fresh();
    }
}
