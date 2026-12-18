<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Crawl;
use App\Models\CrawlScore;
use App\Models\MetricSnapshot;
use App\Models\Page;
use App\Models\Project;
use Carbon\CarbonImmutable;

/** Module 11 test data: analysed crawls with pages and scores, and daily snapshots. */
trait BuildsMonitoringData
{
    protected function analysedCrawl(Project $project, ?int $score = null): Crawl
    {
        $crawl = Crawl::factory()->forProject($project)->completedCrawl()->create(['analysis_status' => 'completed', 'site_facts' => ['robots' => 'found']]);
        if ($score !== null) {
            CrawlScore::query()->create(['crawl_id' => $crawl->id, 'project_id' => $project->id, 'overall' => $score]);
        }

        return $crawl;
    }

    protected function crawledPage(Crawl $crawl, string $path, int $status = 200, array $attributes = []): Page
    {
        $url = rtrim((string) $crawl->project->base_url, '/').$path;

        return Page::factory()->forCrawl($crawl)->withUrl($url)->create($attributes + ['status_code' => $status, 'content_type' => 'text/html; charset=utf-8']);
    }

    /** One snapshot per day; $clicks[0] is the oldest day, the last entry is $endDaysAgo days ago. @param list<int|null> $clicks */
    protected function snapshots(Project $project, array $clicks, int $endDaysAgo = 1): void
    {
        $end = CarbonImmutable::now()->startOfDay()->subDays($endDaysAgo);
        $n = count($clicks);
        foreach ($clicks as $i => $c) {
            MetricSnapshot::query()->updateOrCreate(['project_id' => $project->id, 'date' => $end->subDays($n - 1 - $i)->toDateString()],
                ['clicks' => $c, 'impressions' => $c === null ? null : $c * 20, 'ctr' => $c === null ? null : 0.05, 'avg_position' => $c === null ? null : 8.0]);
        }
    }
}
