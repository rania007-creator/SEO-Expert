<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Monitoring\EvaluateAlertsJob;
use App\Models\Project;
use Illuminate\Console\Command;

/** Module 11: alert rules (also run after each snapshot and key-page check). One queued job per verified project (staggered); one project's failure does not stop the others. */
class MonitorEvaluateAlerts extends Command
{
    protected $signature = 'monitor:evaluate-alerts {--project= : Only this project id}';

    protected $description = 'Evaluate the alert rules of every verified project';

    public function handle(): int
    {
        $queued = 0;
        Project::query()->whereNull('deactivated_at')->whereNotNull('verified_at')
            ->when($this->option('project'), fn ($q) => $q->where('id', (int) $this->option('project')))
            ->orderBy('id')->each(function (Project $project) use (&$queued) {
                EvaluateAlertsJob::dispatch($project->id)->delay(now()->addSeconds(5 * $queued));
                $queued++;
            });
        $this->info("Queued {$queued} job(s).");

        return self::SUCCESS;
    }
}
