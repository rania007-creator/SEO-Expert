<?php

declare(strict_types=1);

namespace App\Jobs\Keywords;

use App\Models\Project;
use App\Services\Keywords\Providers\KeywordMetricsService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Asks the connected keyword-data provider for search volume and difficulty of tracked keywords (M6.7). Quota and key problems are recorded on the connection, never thrown. */
class EnrichKeywordsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(public int $projectId)
    {
        $this->onQueue(Queues::SYNC);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('keywords-enrich-'.$this->projectId))->releaseAfter(60)->expireAfter(1000)];
    }

    public function handle(KeywordMetricsService $service): void
    {
        $project = Project::query()->find($this->projectId);
        if ($project !== null) {
            $service->enrich($project);
        }
    }
}
