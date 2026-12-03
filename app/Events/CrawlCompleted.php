<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Crawl;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired when a crawl finished successfully. Module 3 listens to start the audit (AnalyzeCrawlJob). */
class CrawlCompleted
{
    use Dispatchable;

    public function __construct(public Crawl $crawl) {}
}
