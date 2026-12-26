<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Action;
use App\Models\Crawl;
use App\Models\Project;
use App\Services\Dashboard\DashboardService;
use Carbon\CarbonImmutable;

/**
 * What every section of one report shares: the project, the period and the dashboard numbers of that period, computed once by the same
 * DashboardService the dashboard uses (so a report and the dashboard always agree for the same period).
 */
final class ReportContext
{
    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(
        public readonly Project $project,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly DashboardService $dashboard,
        public readonly int $topN = 20,
    ) {}

    /** @return array<string, mixed> */
    public function performance(): array
    {
        return $this->memo['performance'] ??= $this->dashboard->performance($this->project, $this->from->toDateString(), $this->to->toDateString());
    }

    public function crawl(): ?Crawl
    {
        if (! array_key_exists('crawl', $this->memo)) {
            $this->memo['crawl'] = $this->dashboard->analysedCrawl($this->project);
        }

        return $this->memo['crawl'];
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        return $this->memo['health'] ??= $this->dashboard->health($this->project, $this->crawl());
    }

    /** @return array<string, mixed> */
    public function issues(): array
    {
        return $this->memo['issues'] ??= $this->dashboard->issues($this->project, $this->crawl());
    }

    /** @return array<string, mixed> */
    public function keywords(): array
    {
        return $this->memo['keywords'] ??= $this->dashboard->keywords($this->project);
    }

    public function hasSearch(): bool
    {
        return (bool) ($this->memo['has_search'] ??= ($this->performance()['current']['impressions'] ?? 0) > 0);
    }

    /** Approved changes completed inside the period. */
    public function actionsDone(): int
    {
        return (int) ($this->memo['actions_done'] ??= Action::query()->where('project_id', $this->project->id)->where('status', 'completed')
            ->whereBetween('completed_at', [$this->from->startOfDay(), $this->to->endOfDay()])->count());
    }
}
