<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AnalysisStatus;
use App\Enums\CrawlStatus;
use App\Models\Crawl;
use App\Models\Project;

/** The two newest analysed crawls of a project (the same definition as the audit comparison of Module 3). */
final class Crawls
{
    /** @return array{0: ?Crawl, 1: ?Crawl} latest, previous */
    public static function lastTwo(Project $project): array
    {
        $rows = Crawl::query()->where('project_id', $project->id)->where('status', CrawlStatus::Completed->value)
            ->where('analysis_status', AnalysisStatus::Completed->value)->orderByDesc('id')->limit(2)->get();

        return [$rows->get(0), $rows->get(1)];
    }
}
