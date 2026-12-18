<?php

declare(strict_types=1);

namespace App\Jobs\Audit;

use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Models\Crawl;
use App\Services\Ai\AutoRecommendations;
use App\Services\Audit\AuditRunner;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs the technical audit of one finished crawl on the "crawl" queue. Idempotent: the issues of the crawl are
 * replaced, so running it twice gives the same result. After the last attempt failed() records a user-visible reason.
 */
class AnalyzeCrawlJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public int $uniqueFor = 1900;

    public function __construct(public int $crawlId)
    {
        $this->onQueue(Queues::CRAWL);
    }

    public function uniqueId(): string
    {
        return 'analyze-'.$this->crawlId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(AuditRunner $runner, ?AutoRecommendations $recommendations = null): void
    {
        $crawl = Crawl::find($this->crawlId);
        if ($crawl === null || $crawl->status !== CrawlStatus::Completed) {
            return;
        }

        $runner->run($crawl);
        // Module 8: queue the recommendation run on its own queue; nothing is awaited and a problem here never fails the audit.
        $recommendations?->afterAnalysis($crawl);   // injected by the queue worker
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }

        // Never expose internals (paths, SQL) to the user: a short generic reason; the details are in the log.
        Crawl::whereKey($this->crawlId)->update([
            'analysis_status' => AnalysisStatus::Failed->value,
            'analysis_error' => 'The audit could not be completed because of an unexpected error. Run it again from the crawl page.',
        ]);
    }
}
