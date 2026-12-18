<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertType;
use App\Models\Project;

/**
 * One alert rule (guide M11.6). evaluate() looks at the project's stored data (it never calls the network) and returns the causes that are
 * active now. AlertService raises each one and resolves the alerts of this type whose cause is no longer reported.
 */
interface AlertRule
{
    public function type(): AlertType;

    /** @return list<AlertFinding> */
    public function evaluate(Project $project): array;
}
