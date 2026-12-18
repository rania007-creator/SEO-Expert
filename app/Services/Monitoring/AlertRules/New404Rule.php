<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertType;
use Illuminate\Database\Query\Builder;

class New404Rule extends PageProblemRule
{
    public function type(): AlertType
    {
        return AlertType::Errors404Spike;
    }

    protected function crawlFilter(Builder $q): Builder
    {
        return $q->whereIn('status_code', [404, 410]);
    }

    protected function keyProblem(): string
    {
        return 'not_found';
    }

    protected function describe(int $count, array $sample): array
    {
        return [trans_choice('{1} A page now answers "not found" (404)|[2,*] :count pages now answer "not found" (404)', $count),
            __('Pages that worked before now return 404: :list. Restore them or redirect them to the right page.', ['list' => implode(', ', $sample)])];
    }
}
