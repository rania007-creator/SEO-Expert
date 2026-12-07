<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\AnalysisStatus;
use App\Events\CrawlCompleted;
use App\Jobs\Audit\AnalyzeCrawlJob;
use App\Models\Crawl;

/** Module 3 listens to CrawlCompleted and starts the audit of the crawl. */
class QueueCrawlAnalysis
{
    public function handle(CrawlCompleted $event): void
    {
        Crawl::whereKey($event->crawl->id)->update(['analysis_status' => AnalysisStatus::Queued->value, 'analysis_error' => null]);

        AnalyzeCrawlJob::dispatch($event->crawl->id);
    }
}
