<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Models\Action;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/** One alert per action in a bad state (failed, change not visible, change reverted). Resolves when the action leaves that state. */
abstract class ActionStateRule implements AlertRule
{
    /**
     * @param  Builder<Action>  $q
     * @return Builder<Action>
     */
    abstract protected function filter(Builder $q): Builder;

    /** @return array{0: string, 1: string} */
    abstract protected function describe(Action $a): array;

    public function evaluate(Project $project): array
    {
        return $this->filter(Action::query()->where('project_id', $project->id))->orderBy('id')->limit(200)->get()
            ->map(function (Action $a) {
                [$title, $message] = $this->describe($a);

                return new AlertFinding('action:'.$a->id, $a->risk_level === 'high' ? AlertSeverity::Critical : AlertSeverity::Warning, $title, $message,
                    ['action_id' => $a->id, 'action_title' => $a->title, 'page' => $a->target_ref], (string) $a->attempts.'|'.(string) $a->verified_at?->timestamp);
            })->values()->all();
    }
}
