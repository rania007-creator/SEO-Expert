<?php

declare(strict_types=1);

namespace App\Services\Execution\Contracts;

use App\Models\Project;

/** An executor that can tell whether a project has a website connected (used by the Action Center's integration banner). */
interface KnowsConnection
{
    public function connectedFor(Project $project): bool;
}
