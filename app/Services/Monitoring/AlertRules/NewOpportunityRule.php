<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\Opportunity;
use App\Models\Project;
use App\Support\Clock;

/** Quick wins found in the last 7 days with a score of at least `opportunity_min_score` (Module 6). Information only. */
class NewOpportunityRule implements AlertRule
{
    public function type(): AlertType
    {
        return AlertType::NewOpportunity;
    }

    public function evaluate(Project $project): array
    {
        $rows = Opportunity::query()->where('project_id', $project->id)->where('type', 'quick_win')->where('status', 'open')
            ->where('score', '>=', (int) config('seo.alerts.opportunity_min_score', 70))->where('detected_at', '>=', Clock::now()->subDays(7))
            ->orderByDesc('score')->limit(50)->get(['id', 'query', 'score', 'gain']);
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('id')->sort()->values()->all();

        return [new AlertFinding('quick_wins', AlertSeverity::Info,
            trans_choice('{1} A new quick win was found|[2,*] :count new quick wins were found', $rows->count()),
            __('Keywords close to the first page with a high score: :list. See Keywords → Opportunities.', ['list' => $rows->take(5)->map(fn ($o) => '"'.$o->query.'" ('.$o->score.')')->implode(', ')]),
            ['count' => $rows->count(), 'opportunities' => $rows->map(fn ($o) => ['id' => $o->id, 'query' => $o->query, 'score' => $o->score, 'gain' => $o->gain])->all()],
            sha1(implode(',', $ids)))];
    }
}
