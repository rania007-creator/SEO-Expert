<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\CrawlStatus;
use App\Models\Crawl;
use App\Models\Project;

/** The most recent finished crawl failed. Resolves with the next successful crawl. */
class CrawlFailedRule implements AlertRule
{
    public function type(): AlertType
    {
        return AlertType::CrawlFailed;
    }

    public function evaluate(Project $project): array
    {
        $last = Crawl::query()->where('project_id', $project->id)->whereIn('status', [CrawlStatus::Completed->value, CrawlStatus::Failed->value])->orderByDesc('id')->first();
        if ($last === null || $last->status !== CrawlStatus::Failed) {
            return [];
        }

        return [new AlertFinding('crawl:'.$last->id, AlertSeverity::Warning, __('The latest crawl failed'),
            __('The crawl started :t did not finish. Open Crawl & Audit for the reason and start it again.', ['t' => $last->created_at?->toDateTimeString()]), ['crawl_id' => $last->id])];
    }
}
