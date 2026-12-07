<?php

declare(strict_types=1);

namespace App\Services\Audit\PageSpeed;

use App\Contracts\PageSpeedClient;
use App\Models\Crawl;
use App\Models\Page;

/** Fetches Core Web Vitals for the home page and the most linked pages and stores them in pages.page_metrics. */
class PageSpeedCollector
{
    public function __construct(private PageSpeedClient $client) {}

    /** @return int number of pages that received metrics (0 when PageSpeed is not configured) */
    public function collect(Crawl $crawl): int
    {
        if (! $this->client->enabled()) {
            return 0;
        }

        $strategy = (string) config('seo.audit.pagespeed.strategy', 'mobile');
        $pages = Page::query()->where('crawl_id', $crawl->id)->where('blocked_by_robots', false)
            ->whereBetween('status_code', [200, 299])->where('content_type', 'like', '%html%')
            ->orderBy('depth')->orderByDesc('inbound_links')->orderBy('id')
            ->limit(max(1, (int) config('seo.audit.pagespeed.max_pages')))->get(['id', 'url']);

        $done = 0;
        foreach ($pages as $page) {
            $metrics = $this->client->analyze($page->url, $strategy);
            if ($metrics === null) {
                continue;
            }
            $page->forceFill(['page_metrics' => $metrics + ['collected_at' => now()->toIso8601String()]])->save();
            $done++;
        }

        return $done;
    }
}
