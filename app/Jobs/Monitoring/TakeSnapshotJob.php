<?php

declare(strict_types=1);

namespace App\Jobs\Monitoring;

use App\Models\Project;
use App\Services\Monitoring\SnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Module 11 (M11.4): daily snapshot of one project; the last days are re-computed because Google data arrives late. */
class TakeSnapshotJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $projectId)
    {
        $this->onQueue('default');
    }

    public function handle(SnapshotService $snapshots): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || ! $project->isVerified()) {
            return;
        }
        $today = CarbonImmutable::now()->startOfDay();
        $snapshots->range($project, $today->subDays(max(0, (int) config('seo.monitoring.snapshot_recompute_days', 4))), $today);
        // Fresh figures: evaluate the alert rules right after (guide M11.8: evaluate after snapshots).
        EvaluateAlertsJob::dispatch($project->id);
    }
}
