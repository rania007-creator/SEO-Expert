<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Contracts\ExecutionContract;
use App\Enums\RiskLevel;
use App\Models\Action;
use App\Models\ActionRun;
use App\Models\Integration;
use App\Models\Project;
use App\Models\WebsiteChangeLog;
use App\Services\Actions\ExecutionResult;
use App\Services\Actions\PendingIntegrationExecutor;
use App\Services\Execution\Contracts\KnowsConnection;
use App\Services\Execution\Contracts\SiteAdapter;
use App\Support\Sleeper;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Module 10's implementation of Module 9's ExecutionContract. Module 9's ExecuteActionJob still owns the whole lifecycle (approval and value
 * hash check, the lock that makes an action run once, the stored page value, the stale check, live-page verification and the status); this
 * class only applies the change to the connected website:
 *
 *  1. preflight (read only): connection, supported type, high-risk confirmation, find the page, work out the exact before/after;
 *     temporary errors here are retried a few times (nothing has been written yet);
 *  2. the previous value is stored in `website_change_logs` BEFORE anything is written;
 *  3. already applied → nothing is written; otherwise one compare-and-set write (never repeated automatically);
 *  4. read back: the website must really hold the new value.
 *
 * Without a website connection it behaves exactly like PendingIntegrationExecutor, so Module 9 is unchanged for those projects.
 */
class WebsiteExecutor implements ExecutionContract, KnowsConnection
{
    public function __construct(private WebsiteConnections $connections, private Sleeper $sleeper) {}

    public function connectedFor(Project $project): bool
    {
        return $this->connections->active($project) !== null;
    }

    public function available(Action $action): bool
    {
        $integration = $action->isManual() ? null : $this->connections->active($action->project);

        return $integration !== null && $this->connections->adapter($integration)->unsupportedReason($action->type) === null;
    }

    /** Why this action cannot be applied automatically, or null when it can. */
    public function unavailableReason(Action $action): ?string
    {
        $integration = $this->connections->find($action->project);
        if ($integration === null) {
            return __(PendingIntegrationExecutor::MESSAGE);
        }
        if ($this->connections->active($action->project) === null) {
            return __('The website connection has a problem: :m', ['m' => (string) ($integration->last_error ?: __('test the connection again'))]);
        }

        return $this->connections->adapter($integration)->unsupportedReason($action->type);
    }

    /**
     * Read-only preview: the exact change, without writing anything.
     *
     * @return array{ok: bool, message: string, field?: string, before?: string, after?: string, already?: bool}
     */
    public function preview(Action $action): array
    {
        $reason = $this->unavailableReason($action);
        if ($reason !== null) {
            return ['ok' => false, 'message' => $reason];
        }
        try {
            $change = $this->planWithRetry($this->adapterFor($action), $action);
        } catch (SiteException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => $change->alreadyApplied() ? __('The website already shows this value. Nothing would be written.') : __('This is the exact change that would be written. Nothing was changed.'),
            'field' => $change->field, 'before' => $change->displayBefore, 'after' => $change->displayAfter, 'already' => $change->alreadyApplied()];
    }

    public function execute(Action $action): ExecutionResult
    {
        $integration = $this->connections->active($action->project);
        if ($integration === null) {
            return ExecutionResult::blocked(__(PendingIntegrationExecutor::MESSAGE));
        }
        if ($action->risk_level === RiskLevel::High->value && $action->confirmed_high_risk_at === null) {
            return ExecutionResult::failure(__('This high-risk change has no recorded second confirmation, so it was not applied.'));
        }
        $adapter = $this->connections->adapter($integration);
        $run = ActionRun::query()->where('action_id', $action->id)->where('kind', 'execute')->where('status', 'running')->latest('id')->first();
        $key = hash('sha256', 'execute|'.$action->id.'|'.$action->attempts.'|'.$action->approved_value_hash);

        $wait = $this->waitForWriteSlot($action->project);
        if ($wait !== null) {
            $this->log($action, $integration, $run, hash('sha256', $key.'|rate'), 'refused', null, $wait, $adapter);

            return ExecutionResult::failure($wait);
        }

        try {
            $change = $this->planWithRetry($adapter, $action);
        } catch (SiteException $e) {
            $this->log($action, $integration, $run, $key, 'refused', null, $e->getMessage(), $adapter);

            return ExecutionResult::failure($e->getMessage());
        }

        // FR-36: the previous value is stored before the website is touched.
        $log = $this->log($action, $integration, $run, $key, 'pending', $change, null, $adapter);
        if ($change->alreadyApplied()) {
            $log->update(['status' => 'already', 'request_summary' => $this->summary($adapter)]);

            return ExecutionResult::success(__('The website already showed this value, so nothing was written.'));
        }

        RateLimiter::hit($this->rateKey($action->project), 60);
        try {
            $adapter->write($change, $change->after, $change->before);
        } catch (SiteException $e) {
            $unknown = in_array($e->kind, [SiteException::TIMEOUT, SiteException::CONNECTION, SiteException::SERVER], true);
            $message = $unknown
                ? __('The write was sent but the website did not confirm it (:m). It was not repeated. A retry reads the page first and never writes twice.', ['m' => $e->getMessage()])
                : $e->getMessage();
            $log->update(['status' => $unknown ? 'unknown' : 'failed', 'error' => mb_substr($message, 0, 1000), 'request_summary' => $this->summary($adapter)]);

            return ExecutionResult::failure($message);
        }

        try {
            $now = $adapter->read($change);
        } catch (SiteException $e) {
            $log->update(['status' => 'unknown', 'error' => $e->getMessage(), 'request_summary' => $this->summary($adapter)]);

            return ExecutionResult::failure(__('The change was sent, but it could not be read back: :m', ['m' => $e->getMessage()]));
        }
        if ($now !== $change->after) {
            $message = __('The website accepted the request but did not store the new value. Something on the website (a plugin or cache) may block it.');
            $log->update(['status' => 'ignored', 'error' => $message, 'request_summary' => $this->summary($adapter)]);

            return ExecutionResult::failure($message);
        }
        $log->update(['status' => 'written', 'request_summary' => $this->summary($adapter)]);

        return ExecutionResult::success(__('Applied to the website (:p).', ['p' => $adapter->provider() === 'wordpress' ? 'WordPress' : __('custom API')]));
    }

    /** Module 9 calls nothing here; Module 10's RollbackService handles rollback (with the user and the "force" choice). */
    public function rollback(Action $action): ExecutionResult
    {
        try {
            return app(RollbackService::class)->rollback($action, null, false);
        } catch (Throwable $e) {
            report($e);

            return ExecutionResult::failure(__('The rollback stopped unexpectedly.'));
        }
    }

    public function adapterFor(Action $action): SiteAdapter
    {
        $integration = $this->connections->active($action->project) ?? throw new SiteException(SiteException::UNSUPPORTED, __(PendingIntegrationExecutor::MESSAGE));

        return $this->connections->adapter($integration);
    }

    /** Read-only preflight, retried after temporary errors (nothing has been written at this point). */
    public function planWithRetry(SiteAdapter $adapter, Action $action): PlannedChange
    {
        $delays = array_values(array_map('intval', (array) config('website_execution.read_retry_ms', [500, 2000])));
        for ($attempt = 0; ; $attempt++) {
            try {
                return $adapter->plan($action);
            } catch (SiteException $e) {
                if (! $e->temporary() || ! isset($delays[$attempt])) {
                    throw $e;
                }
                $this->sleeper->sleepMs($delays[$attempt]);
            }
        }
    }

    private function waitForWriteSlot(Project $project): ?string
    {
        $key = $this->rateKey($project);
        $max = max(1, (int) config('website_execution.writes_per_minute', 30));
        if (! RateLimiter::tooManyAttempts($key, $max)) {
            return null;
        }
        $wait = RateLimiter::availableIn($key);
        if ($wait > (int) config('website_execution.rate_wait_seconds', 60)) {
            return __('Too many changes were sent to this website in the last minute. Try again in :s seconds.', ['s' => $wait]);
        }
        $this->sleeper->sleepMs($wait * 1000);

        return null;
    }

    private function rateKey(Project $project): string
    {
        return 'website-writes:'.$project->id;
    }

    private function log(Action $action, Integration $integration, ?ActionRun $run, string $key, string $status, ?PlannedChange $change, ?string $error, SiteAdapter $adapter): WebsiteChangeLog
    {
        // A repeated key (the same attempt seen twice) gets a suffix: the log keeps every row, the unique key only blocks accidental duplicates.
        $exists = WebsiteChangeLog::query()->where('idempotency_key', $key)->exists();

        return WebsiteChangeLog::query()->create([
            'project_id' => $action->project_id, 'action_id' => $action->id, 'action_run_id' => $run?->id, 'kind' => 'execute', 'provider' => $integration->provider->value,
            'status' => $status, 'resource' => $change?->resource, 'field' => $change?->field, 'previous_value' => $change?->before, 'applied_value' => $change?->after,
            'display_before' => $change ? mb_substr($change->displayBefore, 0, 2000) : null, 'display_after' => $change ? mb_substr($change->displayAfter, 0, 2000) : null,
            'error' => $error === null ? null : mb_substr($error, 0, 1000), 'request_summary' => $this->summary($adapter),
            'idempotency_key' => $exists ? hash('sha256', $key.'|'.uniqid('', true)) : $key,
        ]);
    }

    private function summary(SiteAdapter $adapter): string
    {
        return mb_substr(implode("\n", $adapter->requestLog()), 0, 2000);
    }
}
