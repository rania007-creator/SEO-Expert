<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Dashboard\DashboardService;
use Illuminate\Console\Command;
use Throwable;

/** Recomputes the stored dashboard summaries (guide M12.2), for one project or every verified project. Nightly as a safety net. */
class DashboardRefresh extends Command
{
    protected $signature = 'dashboard:refresh {project? : Project id}';

    protected $description = 'Recompute the stored SEO dashboard summaries';

    public function handle(DashboardService $dashboard): int
    {
        $query = Project::query()->whereNotNull('verified_at')->orderBy('id');
        if ($this->argument('project') !== null) {
            $query->whereKey((int) $this->argument('project'));
        }
        $n = 0;
        foreach ($query->cursor() as $project) {
            try {
                $dashboard->refresh($project);
                $n++;
            } catch (Throwable $e) {
                report($e);
                $this->warn('Project '.$project->id.': '.$e->getMessage());
            }
        }
        $this->info("Refreshed {$n} dashboard(s).");

        return self::SUCCESS;
    }
}
