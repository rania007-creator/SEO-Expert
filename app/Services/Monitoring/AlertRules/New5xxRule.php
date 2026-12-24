<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertType;
use Illuminate\Database\Query\Builder;

class New5xxRule extends PageProblemRule
{
    public function type(): AlertType
    {
        return AlertType::Errors5XxSpike;
    }

    protected function crawlFilter(Builder $q): Builder
    {
        return $q->where('status_code', '>=', 500);
    }

    protected function keyProblem(): string
    {
        return 'server_error';
    }

    protected function describe(int $count, array $sample): array
    {
        return [trans_choice('{1} A page has a server error (5xx)|[2,*] :count pages have server errors (5xx)', $count),
            __('The server answered with an error for: :list. Check the hosting and the error logs.', ['list' => implode(', ', $sample)])];
    }
}
