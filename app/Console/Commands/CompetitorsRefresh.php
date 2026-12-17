<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Competitors\CompetitorCrawlJob;
use App\Models\Competitor;
use App\Models\Project;
use Illuminate\Console\Command;

/** Weekly Module 7 refresh (M7.8): one queued job per verified project that has an active competitor not read in the last `refresh_days` days. */
class CompetitorsRefresh extends Command
{
    protected $signature = 'competitors:refresh {--project= : Only this project id} {--force : Ignore how recently competitors were read}';

    protected $description = 'Queue the competitor crawl, keyword read and gap analysis for projects with active competitors';

    public function handle(): int
    {
        $cutoff = now()->subDays((int) config('seo.competitors.refresh_days'));
        $queued = 0;
        Project::query()->whereNull('deactivated_at')->whereNotNull('verified_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('competitors')->whereColumn('competitors.project_id', 'projects.id')->where('competitors.status', 'active')
                ->when(! $this->option('force'), fn ($c) => $c->where(fn ($w) => $w->whereNull('competitors.last_crawled_at')->orWhere('competitors.last_crawled_at', '<', $cutoff))))
            ->when($this->option('project'), fn ($q) => $q->where('id', (int) $this->option('project')))
            ->orderBy('id')->each(function (Project $project) use (&$queued) {
                Competitor::query()->where('project_id', $project->id)->where('status', 'active')->update(['crawl_status' => 'queued']);
                CompetitorCrawlJob::dispatch($project->id)->delay(now()->addSeconds(30 * $queued));
                $queued++;
            });

        $this->info("Queued {$queued} competitor refresh job(s).");

        return self::SUCCESS;
    }
}
