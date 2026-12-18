<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\ExecutionContract;
use App\Enums\ActionStatus;
use App\Jobs\Actions\ExecuteActionJob;
use App\Models\Action;
use App\Services\Actions\ActionWorkflow;
use App\Services\Actions\InvalidTransition;
use Illuminate\Console\Command;

/** Every minute: queue the scheduled actions that are due (verified projects only) and fail the ones stuck in "executing". */
class ActionsDispatchDue extends Command
{
    protected $signature = 'actions:dispatch-due';

    protected $description = 'Queue scheduled actions that are due and fail executions that never finished';

    public function handle(ExecutionContract $executor, ActionWorkflow $workflow): int
    {
        $queued = 0;
        Action::query()->with('project')->where('status', ActionStatus::Scheduled->value)->where('scheduled_for', '<=', now())->orderBy('scheduled_for')->limit(200)->get()
            ->each(function (Action $a) use ($executor, &$queued) {
                if (! $a->project->isVerified() || ! $executor->available($a)) {
                    return;   // paused: unverified project, or no integration yet (the action keeps its schedule)
                }
                ExecuteActionJob::dispatch($a->id)->onQueue('execution');
                $queued++;
            });

        $stuck = 0;
        $limit = now()->subMinutes((int) config('seo.actions.execution_timeout_minutes', 15));
        Action::query()->with('project')->where('status', ActionStatus::Executing->value)->where('executed_at', '<', $limit)->limit(200)->get()->each(function (Action $a) use ($workflow, &$stuck) {
            try {
                $workflow->transition($a, ActionStatus::Failed, null, __('The execution timed out.'), ['last_error' => __('The execution timed out.'), 'lock_token' => null], 'action.failed');
                $stuck++;
            } catch (InvalidTransition) {
            }
        });
        $this->info("Queued {$queued}, timed out {$stuck}.");

        return self::SUCCESS;
    }
}
