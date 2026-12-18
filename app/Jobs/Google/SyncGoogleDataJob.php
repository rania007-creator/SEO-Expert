<?php

declare(strict_types=1);

namespace App\Jobs\Google;

use App\Jobs\Keywords\DetectOpportunitiesJob;
use App\Models\Integration;
use App\Models\SyncRun;
use App\Services\Google\GoogleSyncService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Imports Search Console / Analytics data of one integration on the "sync" queue. Idempotent (upserts), never overlaps
 * with itself for the same integration, backs off between attempts, and records a user-visible reason when it gives up.
 */
class SyncGoogleDataJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 1800;

    public function __construct(public int $integrationId, public ?int $runId = null)
    {
        $this->onQueue(Queues::SYNC);
    }

    /** @return list<int> seconds */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('google-sync-'.$this->integrationId))->releaseAfter(120)->expireAfter(2000)];
    }

    public function handle(GoogleSyncService $sync): void
    {
        $integration = Integration::with('project')->find($this->integrationId);
        $run = $this->runId ? SyncRun::find($this->runId) : null;

        // Disconnected, revoked, unverified or without a property: syncing is paused and nothing is recorded as an error.
        if ($integration === null || ! $sync->canSync($integration)) {
            $run?->forceFill(['status' => SyncRun::FAILED, 'error' => 'Syncing is paused for this project.', 'finished_at' => now()])->save();

            return;
        }
        if ($run !== null && $run->integration_id !== $integration->id) {
            return;
        }

        $outcome = $sync->sync($integration, $run, $run->type ?? 'auto');

        // Module 6: new search data means new keywords, ranking snapshots and opportunities.
        if (in_array($outcome->run->status, [SyncRun::SUCCESS, SyncRun::PARTIAL], true)) {
            DetectOpportunitiesJob::dispatch($integration->project_id);
        }

        // Quota or temporary Google trouble: come back later (the sync resumes at the failed chunk).
        if ($outcome->retryAfter !== null && $this->attempts() < $this->tries) {
            $this->release($outcome->retryAfter);
        }
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }
        // A short generic reason; details (which can include paths or SQL) stay in the log.
        SyncRun::query()->where('integration_id', $this->integrationId)->whereIn('status', [SyncRun::QUEUED, SyncRun::RUNNING])
            ->update(['status' => SyncRun::FAILED, 'error' => 'The import stopped because of an unexpected error. It is retried by the next scheduled sync.', 'finished_at' => now()]);
    }
}
