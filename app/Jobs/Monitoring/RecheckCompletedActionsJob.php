<?php

declare(strict_types=1);

namespace App\Jobs\Monitoring;

use App\Models\Project;
use App\Services\Monitoring\VerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Module 11 (M11.3): daily regression guard; re-reads the changes completed in the last 30 days and flags the ones that were undone. */
class RecheckCompletedActionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $projectId)
    {
        $this->onQueue('default');
    }

    public function handle(VerificationService $verification): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null || ! $project->isVerified()) {
            return;
        }
        $verification->guard($project);
    }
}
