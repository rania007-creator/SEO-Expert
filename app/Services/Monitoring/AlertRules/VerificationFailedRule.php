<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\ActionStatus;
use App\Enums\AlertType;
use App\Models\Action;
use Illuminate\Database\Eloquent\Builder;

class VerificationFailedRule extends ActionStateRule
{
    public function type(): AlertType
    {
        return AlertType::VerificationFailed;
    }

    protected function filter(Builder $q): Builder
    {
        return $q->where('status', ActionStatus::Completed->value)->where('verification_status', 'failed')->whereNull('rolled_back_at');
    }

    protected function describe(Action $a): array
    {
        return [__('Change not visible on the website: :t', ['t' => $a->title]),
            __(':n The website stored the change, but the public page does not show it (a cache, CDN or plugin may override it). Clear the cache, then use "Re-check now", or roll the change back.', ['n' => (string) $a->verification_note])];
    }
}
