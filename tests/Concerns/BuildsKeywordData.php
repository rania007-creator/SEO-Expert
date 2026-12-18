<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Project;
use App\Services\Keywords\RefreshKeywordsService;
use App\Support\Clock;
use Carbon\Carbon;

/** Search Console rows with exact, hand-countable numbers for the Module 6 tests. Newest imported day = 2 days ago (the Search Console lag). */
trait BuildsKeywordData
{
    use BuildsGoogleData;

    protected function newProject(): Project
    {
        return $this->createProject(attributes: ['domain' => 'example-shop.com', 'base_url' => 'https://example-shop.com']);
    }

    /** Inserts 28 daily rows for the current window (days 2–29 ago) and, when given, the previous window (days 30–57 ago). */
    protected function seedQuery(Project $project, string $query, string $page, int $dayClicks, int $dayImpr, float $pos, ?array $previous = null): void
    {
        $rows = [];
        for ($i = 0; $i < 28; $i++) {
            $rows[] = $this->searchRow($this->day(2 + $i), $query, $page, $dayClicks, $dayImpr, $pos);
            if ($previous !== null) {
                $rows[] = $this->searchRow($this->day(30 + $i), $query, $page, $previous[0], $previous[1], $previous[2]);
            }
        }
        $this->insertSearch($project, $rows);
    }

    /** One of each opportunity type; see tests/Fixtures/keywords/expected-opportunities.json. */
    protected function seedOpportunityDataset(Project $project): void
    {
        $p = 'https://example-shop.com/';
        $this->seedQuery($project, 'quick win kw', $p.'a', 1, 36, 8.0, [1, 36, 8.0]);
        $this->seedQuery($project, 'low ctr kw', $p.'b', 1, 36, 2.0, [1, 36, 2.0]);
        $this->seedQuery($project, 'declining kw', $p.'c', 1, 18, 20.0, [4, 18, 20.0]);
        $this->seedQuery($project, 'rising kw', $p.'d', 1, 14, 20.0, [0, 4, 20.0]);
        $this->seedQuery($project, 'cannibal kw', $p.'e1', 0, 7, 30.0, [0, 7, 30.0]);
        $this->seedQuery($project, 'cannibal kw', $p.'e2', 0, 7, 31.0, [0, 7, 31.0]);
        $this->seedQuery($project, 'stable kw', $p.'f', 0, 20, 40.0, [0, 20, 40.0]);
        $this->seedQuery($project, 'tiny kw', $p.'g', 0, 1, 5.0);     // 28 impressions: below min_impressions
    }

    protected function runPipeline(Project $project): array
    {
        Carbon::setTestNow(Clock::now());

        return app(RefreshKeywordsService::class)->run($project);
    }
}
