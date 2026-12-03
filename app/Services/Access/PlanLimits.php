<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Models\User;

/** Hook for subscription limits; enforced in Extension E3. Always allows for now. */
class PlanLimits
{
    public function allows(User $user, string $resource): bool
    {
        return true;
    }
}
