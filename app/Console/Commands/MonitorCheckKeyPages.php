<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Monitoring\RecheckKeyPagesJob;
use App\Models\Project;
use Illuminate\Console\Command;

/** Module 11: daily key-page checks between crawls. One queued job per verified project (staggered); one project's failure does not stop the others. */
class MonitorCheckKeyPages extends Command
{
    protected $signature = 'monitor:check-key-pages {--project= : Only this project id}';

    protected $description = 'Check the key pages of every verified project for new 404, 5xx and noindex problems';

    public function handle(): int
    {
        $queued = 0;
        Project::query()->whereNull('deactivated_at')->whereNotNull('verified_at')
            ->when($this->option('project'), fn ($q) => $q->where('id', (int) $this->option('project')))
            ->orderBy('id')->each(function (Project $project) use (&$queued) {
                RecheckKeyPagesJob::dispatch($project->id)->delay(now()->addSeconds(5 * $queued));
                $queued++;
            });
        $this->info("Queued {$queued} job(s).");

        return self::SUCCESS;
    }
}
