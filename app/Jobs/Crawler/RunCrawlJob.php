<?php

declare(strict_types=1);

namespace App\Jobs\Crawler;

use App\Models\Crawl;
use App\Services\Crawler\CrawlerService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs one crawl on the "crawl" queue. Pages are committed in batches, so a retry after a crash resumes from the
 * saved pages and never duplicates them (unique crawl_id + url_hash). After the last attempt failed() records a
 * user-visible reason and frees the project's crawl lock.
 */
class RunCrawlJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 3600;

    public int $uniqueFor = 3700;

    public function __construct(public int $crawlId)
    {
        $this->onQueue(Queues::CRAWL);
    }

    public function uniqueId(): string
    {
        return 'crawl-'.$this->crawlId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(CrawlerService $crawler): void
    {
        $crawl = Crawl::find($this->crawlId);
        if ($crawl === null) {
            return;
        }

        $crawler->run($crawl);
    }

    public function failed(?Throwable $exception): void
    {
        $crawl = Crawl::find($this->crawlId);
        if ($crawl === null) {
            return;
        }

        // Never expose internals (paths, SQL) to the user: a short generic reason; the details are in the log.
        $reason = 'The crawl stopped because of an unexpected error. The pages crawled so far were kept.';
        if ($exception !== null) {
            report($exception);
        }

        app(CrawlerService::class)->markFailed($crawl, $reason);
    }
}
