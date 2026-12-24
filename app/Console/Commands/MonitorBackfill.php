<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Monitoring\SnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Module 11: fill metric_snapshots for past days from the data already imported (idempotent: a day is replaced, never duplicated). */
class MonitorBackfill extends Command
{
    protected $signature = 'monitor:backfill {project : Project id} {--days=90 : How many days back}';

    protected $description = 'Compute the monitoring snapshots of past days for one project';

    public function handle(SnapshotService $snapshots): int
    {
        $project = Project::query()->find((int) $this->argument('project'));
        if ($project === null) {
            $this->error('Project not found.');

            return self::FAILURE;
        }
        $days = max(1, min(730, (int) $this->option('days')));
        $today = CarbonImmutable::now()->startOfDay();
        $n = $snapshots->range($project, $today->subDays($days - 1), $today);
        $this->info("Wrote {$n} day(s) for project {$project->id}.");

        return self::SUCCESS;
    }
}
