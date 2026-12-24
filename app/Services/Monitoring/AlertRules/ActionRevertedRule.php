<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\ActionStatus;
use App\Enums\AlertType;
use App\Models\Action;
use Illuminate\Database\Eloquent\Builder;

class ActionRevertedRule extends ActionStateRule
{
    public function type(): AlertType
    {
        return AlertType::ActionReverted;
    }

    protected function filter(Builder $q): Builder
    {
        return $q->where('status', ActionStatus::Completed->value)->where('verification_status', 'reverted')->whereNull('rolled_back_at');
    }

    protected function describe(Action $a): array
    {
        return [__('A change was undone on the website: :t', ['t' => $a->title]),
            __(':n Someone or something (an editor, a plugin, a theme update) changed the page again after SEO EXPERT applied the change.', ['n' => (string) $a->verification_note])];
    }
}
