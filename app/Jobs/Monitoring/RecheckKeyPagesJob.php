<?php

declare(strict_types=1);

namespace App\Jobs\Monitoring;

use App\Models\Project;
use App\Services\Monitoring\KeyPageMonitor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Module 11 (M11.5): daily check of the key pages of one project between crawls (polite, SSRF-guarded, verified projects only). */
class RecheckKeyPagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $projectId)
    {
        $this->onQueue('crawl');
    }

    public function handle(KeyPageMonitor $monitor): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || ! $project->isVerified()) {
            return;
        }
        $monitor->check($project);
        EvaluateAlertsJob::dispatch($project->id);
    }
}
