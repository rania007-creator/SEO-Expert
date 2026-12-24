<?php

declare(strict_types=1);

namespace App\Jobs\Monitoring;

use App\Models\Project;
use App\Services\Monitoring\AlertEvaluator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Module 11 (M11.6): run every alert rule for one project. */
class EvaluateAlertsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $projectId)
    {
        $this->onQueue('default');
    }

    public function handle(AlertEvaluator $evaluator): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null) {
            return;
        }
        $evaluator->evaluate($project);
    }
}
