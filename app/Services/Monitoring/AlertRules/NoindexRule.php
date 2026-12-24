<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertType;
use Illuminate\Database\Query\Builder;

class NoindexRule extends PageProblemRule
{
    public function type(): AlertType
    {
        return AlertType::NoindexDetected;
    }

    protected function crawlFilter(Builder $q): Builder
    {
        return $q->whereBetween('status_code', [200, 299])->where(fn (Builder $w) => $w->where('robots_meta', 'like', '%noindex%')->orWhere('x_robots_tag', 'like', '%noindex%'));
    }

    protected function keyProblem(): string
    {
        return 'noindex';
    }

    protected function describe(int $count, array $sample): array
    {
        return [trans_choice('{1} A page is now hidden from search (noindex)|[2,*] :count pages are now hidden from search (noindex)', $count),
            __('These pages tell search engines not to index them: :list. If that is not intended, remove the noindex.', ['list' => implode(', ', $sample)])];
    }
}
