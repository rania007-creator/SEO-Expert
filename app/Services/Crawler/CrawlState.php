<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use SplQueue;

/** Mutable working state of one run (kept out of the service so the service stays stateless). */
final class CrawlState
{
    /** @var SplQueue<array{0: string, 1: string, 2: int}> */
    public SplQueue $queue;

    /** @var SplQueue<array{0: string, 1: string, 2: int}> sitemap-only URLs, crawled after everything reachable by links */
    public SplQueue $seeds;

    /** @var array<string, true> */
    public array $visited = [];

    /** @var array<string, true> */
    public array $queued = [];

    /** @var array<string, FetchResult> final responses already fetched while following a redirect */
    public array $prefetched = [];

    public int $crawled = 0;

    public int $errors = 0;

    public bool $requested = false;

    public function pending(): int
    {
        return $this->queue->count() + $this->seeds->count();
    }

    public function hasWork(): bool
    {
        return ! $this->queue->isEmpty() || ! $this->seeds->isEmpty();
    }

    public function __construct(public int $maxPages, public int $maxDepth, public int $delayMs, public int $batchSize)
    {
        $this->queue = new SplQueue;
        $this->seeds = new SplQueue;
    }
}
