<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CrawlStatus;
use App\Enums\CrawlTrigger;
use App\Enums\ProjectStatus;
use App\Exceptions\CrawlAlreadyRunningException;
use App\Exceptions\CrawlNotAllowedException;
use App\Models\Crawl;
use App\Models\Project;
use App\Services\Crawler\CrawlStarter;
use Illuminate\Console\Command;

class CrawlScheduled extends Command
{
    protected $signature = 'crawl:scheduled';

    protected $description = 'Start the automatic re-crawls (weekly / monthly) that are due';

    public function handle(CrawlStarter $starter): int
    {
        $started = $skipped = 0;

        $projects = Project::query()->whereNotNull('verified_at')->where('status', ProjectStatus::Active->value)->get();
        foreach ($projects as $project) {
            $interval = match ($project->autoRecrawl()) {
                'weekly' => 7,
                'monthly' => 30,
                default => null,
            };
            if ($interval === null) {
                continue;
            }

            $last = Crawl::query()->where('project_id', $project->id)->whereNot('status', CrawlStatus::Failed->value)->max('created_at');
            if ($last !== null && now()->diffInDays($last, true) < $interval) {
                continue;
            }

            try {
                $starter->start($project, null, [], CrawlTrigger::Scheduled);
                $started++;
            } catch (CrawlNotAllowedException|CrawlAlreadyRunningException) {
                $skipped++;
            }
        }

        $this->info("Started {$started} scheduled crawl(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
