<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\CrawlScore;
use App\Models\Project;

/** The overall health score of the latest analysed crawl is at least `score_drop_points` below the one before. */
class ScoreDropRule implements AlertRule
{
    public function type(): AlertType
    {
        return AlertType::ScoreDrop;
    }

    public function evaluate(Project $project): array
    {
        [$latest, $previous] = Crawls::lastTwo($project);
        if ($latest === null || $previous === null) {
            return [];
        }
        $now = CrawlScore::query()->where('crawl_id', $latest->id)->value('overall');
        $before = CrawlScore::query()->where('crawl_id', $previous->id)->value('overall');
        if ($now === null || $before === null || (int) $before - (int) $now < (int) config('seo.alerts.score_drop_points', 10)) {
            return [];
        }

        return [new AlertFinding('crawl:'.$latest->id, AlertSeverity::Warning, __('Health score dropped from :b to :n', ['b' => $before, 'n' => $now]),
            __('The latest crawl scored :n, the one before :b. The audit comparison shows what is new.', ['n' => $now, 'b' => $before]),
            ['before' => (int) $before, 'now' => (int) $now, 'crawl_id' => $latest->id])];
    }
}
