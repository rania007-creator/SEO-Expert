<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Keywords\DetectOpportunitiesJob;
use App\Models\Project;
use Illuminate\Console\Command;

/** Nightly Module 6 refresh: one queued job per verified project that has imported search data. */
class KeywordsRefresh extends Command
{
    protected $signature = 'keywords:refresh {--project= : Only this project id}';

    protected $description = 'Queue the keyword, ranking snapshot and opportunity refresh for every project with search data';

    public function handle(): int
    {
        $queued = 0;
        Project::query()->whereNull('deactivated_at')->whereNotNull('verified_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('search_metrics')->whereColumn('search_metrics.project_id', 'projects.id'))
            ->when($this->option('project'), fn ($q) => $q->where('id', (int) $this->option('project')))
            ->orderBy('id')->each(function (Project $project) use (&$queued) {
                DetectOpportunitiesJob::dispatch($project->id)->delay(now()->addSeconds(10 * $queued));
                $queued++;
            });

        $this->info("Queued {$queued} keyword refresh job(s).");

        return self::SUCCESS;
    }
}
