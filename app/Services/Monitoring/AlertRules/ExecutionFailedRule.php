<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\ActionStatus;
use App\Enums\AlertType;
use App\Models\Action;
use Illuminate\Database\Eloquent\Builder;

class ExecutionFailedRule extends ActionStateRule
{
    public function type(): AlertType
    {
        return AlertType::ExecutionFailed;
    }

    protected function filter(Builder $q): Builder
    {
        return $q->where('status', ActionStatus::Failed->value);
    }

    protected function describe(Action $a): array
    {
        return [__('Action failed: :t', ['t' => $a->title]), __(':e A manager can retry it in the Action Center.', ['e' => (string) $a->last_error])];
    }
}
