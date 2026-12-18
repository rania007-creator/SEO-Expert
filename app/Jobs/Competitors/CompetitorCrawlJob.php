<?php

declare(strict_types=1);

namespace App\Jobs\Competitors;

use App\Models\Project;
use App\Services\Competitors\CompetitorRefreshService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Module 7 refresh of one project's competitors on the "crawl" queue (M7.3): crawl, read keywords, analyse gaps. Never overlaps for one project.
 * A failure is recorded on each competitor by the service; the job itself only retries when something unexpected escapes.
 */
class CompetitorCrawlJob implements ShouldQueue
{
    use Queueable;

    // Jobs of one project wait for each other (one crawl at a time), so a release is normal and must not count as a failure: retry for up to 30 minutes.
    public int $tries = 0;

    public int $maxExceptions = 2;

    public int $timeout = 1800;

    /** @param int|null $competitorId refresh only this competitor */
    public function __construct(public int $projectId, public ?int $competitorId = null)
    {
        $this->onQueue(Queues::CRAWL);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('competitors-refresh-'.$this->projectId))->releaseAfter(5)->expireAfter(2000)];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function handle(CompetitorRefreshService $service): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project === null) {
            return;
        }
        $service->run($project, $this->competitorId);
    }
}
