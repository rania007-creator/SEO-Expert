<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Models\Project;
use App\Services\Monitoring\AlertRules\ActionRevertedRule;
use App\Services\Monitoring\AlertRules\AlertRule;
use App\Services\Monitoring\AlertRules\CrawlFailedRule;
use App\Services\Monitoring\AlertRules\ExecutionFailedRule;
use App\Services\Monitoring\AlertRules\IntegrationErrorRule;
use App\Services\Monitoring\AlertRules\New404Rule;
use App\Services\Monitoring\AlertRules\New5xxRule;
use App\Services\Monitoring\AlertRules\NewOpportunityRule;
use App\Services\Monitoring\AlertRules\NewTechnicalIssueRule;
use App\Services\Monitoring\AlertRules\NoindexRule;
use App\Services\Monitoring\AlertRules\RankingDropRule;
use App\Services\Monitoring\AlertRules\RankingGainRule;
use App\Services\Monitoring\AlertRules\ScoreDropRule;
use App\Services\Monitoring\AlertRules\TrafficDropRule;
use App\Services\Monitoring\AlertRules\VerificationFailedRule;
use Throwable;

/** Runs every alert rule for a project: raises what is active, resolves what cleared. One broken rule never stops the others. */
class AlertEvaluator
{
    public const RULES = [
        TrafficDropRule::class, New404Rule::class, New5xxRule::class, NoindexRule::class, RankingDropRule::class, RankingGainRule::class,
        NewOpportunityRule::class, NewTechnicalIssueRule::class, ScoreDropRule::class, CrawlFailedRule::class, ExecutionFailedRule::class,
        VerificationFailedRule::class, ActionRevertedRule::class, IntegrationErrorRule::class,
    ];

    public function __construct(private AlertService $alerts) {}

    /**
     * @param  list<class-string<AlertRule>>|null  $only  a subset of RULES (default: all)
     * @return array{raised: int, resolved: int, errors: int}
     */
    public function evaluate(Project $project, ?array $only = null): array
    {
        $out = ['raised' => 0, 'resolved' => 0, 'errors' => 0];
        foreach ($only ?? self::RULES as $class) {
            /** @var AlertRule $rule */
            $rule = app($class);
            try {
                $seeds = [];
                foreach ($rule->evaluate($project) as $f) {
                    $this->alerts->raise($project, $rule->type(), $f->severity, $f->title, $f->message, $f->data, $f->seed, $f->occurrence);
                    $seeds[] = $f->seed;
                    $out['raised']++;
                }
                $out['resolved'] += $this->alerts->resolveMissing($project, $rule->type(), $seeds);
            } catch (Throwable $e) {
                report($e);
                $out['errors']++;
            }
        }

        return $out;
    }
}
