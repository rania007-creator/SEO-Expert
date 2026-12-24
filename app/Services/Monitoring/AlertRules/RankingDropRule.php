<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;

class RankingDropRule extends RankingMoveRule
{
    public function type(): AlertType
    {
        return AlertType::RankingDrop;
    }

    protected function direction(): int
    {
        return 1;
    }

    protected function severity(): AlertSeverity
    {
        return AlertSeverity::Warning;
    }

    protected function describe(array $moves): array
    {
        return [trans_choice('{1} A tracked keyword lost rankings|[2,*] :count tracked keywords lost rankings', count($moves)),
            __('Average position, last 7 days against the 7 days before: :list.', ['list' => $this->list($moves)])];
    }
}
