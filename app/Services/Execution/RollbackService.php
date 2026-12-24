<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Enums\ActionStatus;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\User;
use App\Models\WebsiteChangeLog;
use App\Services\Actions\ActionWorkflow;
use App\Services\Actions\ExecutionResult;
use Illuminate\Support\Facades\Cache;

/**
 * Puts back the value a completed action replaced (guide M10.6). It uses the previous value stored before the write, writes with compare-and-set,
 * reads back, and records its own `action_runs` row (kind `rollback`) and a change log row. It refuses when the website changed since the write,
 * unless the owner forces it. The action keeps status Completed (Module 9 has no edge out of Completed); `rolled_back_at` marks it.
 */
class RollbackService
{
    public function __construct(private WebsiteConnections $connections, private ActionWorkflow $workflow) {}

    /** The last change SEO Expert really wrote for this action, if it can still be rolled back. */
    public function rollbackable(Action $action): ?WebsiteChangeLog
    {
        if ($action->status !== ActionStatus::Completed || $action->rolled_back_at !== null) {
            return null;
        }

        return WebsiteChangeLog::query()->where('action_id', $action->id)->where('kind', 'execute')->where('status', 'written')->latest('id')->first();
    }

    public function rollback(Action $action, ?User $by, bool $force): ExecutionResult
    {
        $log = $this->rollbackable($action);
        if ($log === null) {
            return ExecutionResult::failure(__('There is nothing to roll back: only a completed change that SEO Expert wrote itself can be rolled back, once.'));
        }
        $lock = Cache::lock('website-rollback:'.$action->id, 120);
        if (! $lock->get()) {
            return ExecutionResult::failure(__('A rollback of this action is already running.'));
        }
        try {
            return $this->run($action, $log, $by, $force);
        } finally {
            $lock->release();
        }
    }

    private function run(Action $action, WebsiteChangeLog $log, ?User $by, bool $force): ExecutionResult
    {
        $integration = $this->connections->active($action->project);
        if ($integration === null || $integration->provider->value !== $log->provider) {
            return $this->failed($action, $by, null, __('The website connection that applied this change is no longer connected.'));
        }
        $adapter = $this->connections->adapter($integration);
        $resource = (array) $log->resource;
        $change = new PlannedChange(['type' => (string) ($resource['type'] ?? ''), 'id' => $resource['id'] ?? '', 'url' => (string) ($resource['url'] ?? '')], (string) $log->field,
            $log->applied_value, $log->previous_value, (string) $log->display_after, (string) $log->display_before);
        $run = ActionRun::query()->create(['action_id' => $action->id, 'kind' => 'rollback', 'status' => 'running', 'started_at' => now()]);

        try {
            $now = $adapter->read($change);
            if ($now === $log->previous_value) {
                return $this->done($action, $by, $run, $log, $now, $adapter->requestLog(), __('The website already showed the previous value; nothing was written.'), 'already');
            }
            if ($now !== $log->applied_value && ! $force) {
                return $this->failed($action, $by, $run, __('The page was changed on the website after this change was applied, so the rollback would overwrite that edit. The owner can force it.'));
            }
            $rollbackLog = $this->record($action, $by, $run, $log, $now, 'pending', null, $adapter->requestLog());
            $adapter->write($change, $log->previous_value, $now);
            if ($adapter->read($change) !== $log->previous_value) {
                $rollbackLog->update(['status' => 'ignored', 'error' => __('The website did not store the previous value.'), 'request_summary' => implode("\n", $adapter->requestLog())]);

                return $this->failed($action, $by, $run, __('The website accepted the rollback but did not store the previous value.'));
            }
            $rollbackLog->update(['status' => 'written', 'request_summary' => mb_substr(implode("\n", $adapter->requestLog()), 0, 2000)]);

            return $this->done($action, $by, $run, $log, $now, [], __('The previous value was restored on the website.'), null);
        } catch (SiteException $e) {
            return $this->failed($action, $by, $run, $e->getMessage());
        }
    }

    /** @param list<string> $requests */
    private function done(Action $action, ?User $by, ActionRun $run, WebsiteChangeLog $log, ?string $now, array $requests, string $message, ?string $recordStatus): ExecutionResult
    {
        if ($recordStatus !== null) {
            $this->record($action, $by, $run, $log, $now, $recordStatus, null, $requests);
        }
        $action->forceFill(['rolled_back_at' => now()])->save();
        $run->update(['status' => 'success', 'message' => $message, 'finished_at' => now()]);
        $this->workflow->note($action, $by, 'action.rolled_back', $message, ['value' => mb_substr((string) $log->display_after, 0, 300)], ['value' => mb_substr((string) $log->display_before, 0, 300)]);

        return ExecutionResult::success($message);
    }

    private function failed(Action $action, ?User $by, ?ActionRun $run, string $message): ExecutionResult
    {
        $run?->update(['status' => 'failed', 'error' => $message, 'finished_at' => now()]);
        $this->workflow->note($action, $by, 'action.rollback_failed', __('Rollback failed: :m', ['m' => $message]));

        return ExecutionResult::failure($message);
    }

    /** @param list<string> $requests */
    private function record(Action $action, ?User $by, ActionRun $run, WebsiteChangeLog $log, ?string $now, string $status, ?string $error, array $requests): WebsiteChangeLog
    {
        return WebsiteChangeLog::query()->create([
            'project_id' => $action->project_id, 'action_id' => $action->id, 'action_run_id' => $run->id, 'user_id' => $by?->id, 'kind' => 'rollback', 'provider' => $log->provider,
            'status' => $status, 'resource' => $log->resource, 'field' => $log->field, 'previous_value' => $now, 'applied_value' => $log->previous_value,
            'display_before' => $log->display_after, 'display_after' => $log->display_before, 'error' => $error, 'request_summary' => mb_substr(implode("\n", $requests), 0, 2000),
            'idempotency_key' => hash('sha256', 'rollback|'.$log->id.'|'.uniqid('', true)),
        ]);
    }
}
