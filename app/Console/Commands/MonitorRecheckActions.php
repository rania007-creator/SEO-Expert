<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Monitoring\RecheckCompletedActionsJob;
use App\Models\Project;
use Illuminate\Console\Command;

/** Module 11: daily regression guard for executed changes. One queued job per verified project (staggered); one project's failure does not stop the others. */
class MonitorRecheckActions extends Command
{
    protected $signature = 'monitor:recheck-actions {--project= : Only this project id}';

    protected $description = 'Re-check the changes completed in the last 30 days (regression guard)';

    public function handle(): int
    {
        $queued = 0;
        Project::query()->whereNull('deactivated_at')->whereNotNull('verified_at')
            ->when($this->option('project'), fn ($q) => $q->where('id', (int) $this->option('project')))
            ->orderBy('id')->each(function (Project $project) use (&$queued) {
                RecheckCompletedActionsJob::dispatch($project->id)->delay(now()->addSeconds(5 * $queued));
                $queued++;
            });
        $this->info("Queued {$queued} job(s).");

        return self::SUCCESS;
    }
}
