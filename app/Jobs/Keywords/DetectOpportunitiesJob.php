<?php

declare(strict_types=1);

namespace App\Jobs\Keywords;

use App\Models\Project;
use App\Services\Keywords\RefreshKeywordsService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Module 6 pipeline for one project on the "sync" queue (M6.5): keywords, figures, ranking snapshots and opportunities.
 * Dispatched after every successful Google import and nightly. Idempotent (upserts), never overlaps for one project.
 */
class DetectOpportunitiesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public int $projectId)
    {
        $this->onQueue(Queues::SYNC);
    }

    /** @return list<int> seconds */
    public function backoff(): array
    {
        return [60, 300];
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('keywords-refresh-'.$this->projectId))->releaseAfter(60)->expireAfter(2000)];
    }

    public function handle(RefreshKeywordsService $pipeline): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || ! $project->isVerified()) {
            return;
        }
        $pipeline->run($project);
    }
}
