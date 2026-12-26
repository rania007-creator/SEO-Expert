<?php

declare(strict_types=1);

namespace App\Jobs\Dashboard;

use App\Models\Project;
use App\Services\Dashboard\DashboardService;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Recomputes the stored dashboard summary of one project (guide M12.2, queue `default`). Dispatched after crawl analysis, a Google sync, a metric
 * snapshot and a completed action (ReportingServiceProvider), always after the database transaction committed.
 *
 * Unique per project: while one refresh of a project is waiting or running, another dispatch is dropped (no duplicate concurrent refreshes).
 * It never throws: a failed refresh is reported and the dashboard computes the numbers directly when it is opened, so a problem here can never
 * break the crawl, sync or action that triggered it.
 */
class RefreshDashboardSummaryJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 120;

    public function __construct(public int $projectId)
    {
        $this->onQueue(Queues::DEFAULT);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->projectId;
    }

    public function handle(DashboardService $dashboard): void
    {
        try {
            $project = Project::query()->find($this->projectId);
            if ($project !== null) {
                $dashboard->refresh($project);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
