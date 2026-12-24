<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\Issue;
use App\Models\Project;

/** Critical or high issues that are new (or came back) in the latest analysed crawl compared with the one before (Module 3 definition). */
class NewTechnicalIssueRule implements AlertRule
{
    public function type(): AlertType
    {
        return AlertType::NewTechnicalIssue;
    }

    public function evaluate(Project $project): array
    {
        [$latest, $previous] = Crawls::lastTwo($project);
        if ($latest === null || $previous === null) {
            return [];
        }
        $issues = Issue::query()->where('crawl_id', $latest->id)->where('status', 'open')->whereIn('severity', ['critical', 'high'])
            ->where(fn ($q) => $q->where('is_regression', true)->orWhereColumn('first_seen_at', 'last_seen_at'))
            ->orderByRaw("FIELD(severity, 'critical', 'high')")->get(['id', 'rule_code', 'severity']);
        if ($issues->isEmpty()) {
            return [];
        }
        $byRule = $issues->groupBy('rule_code')->map->count()->sortDesc();

        return [new AlertFinding('crawl:'.$latest->id, $issues->contains('severity', 'critical') ? AlertSeverity::Critical : AlertSeverity::Warning,
            trans_choice('{1} The latest crawl found a new serious issue|[2,*] The latest crawl found :count new serious issues', $issues->count()),
            __('New critical or high issues since the previous crawl: :list. See Crawl & Audit.', ['list' => $byRule->take(5)->map(fn ($n, $code) => $code.' ×'.$n)->implode(', ')]),
            ['count' => $issues->count(), 'crawl_id' => $latest->id, 'rules' => $byRule->all()])];
    }
}
