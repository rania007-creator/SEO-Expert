<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Contracts\ExecutionContract;
use App\Models\Action;

/** Default executor until Module 10 brings the WordPress and custom-API adapters: it applies nothing and says why. */
class PendingIntegrationExecutor implements ExecutionContract
{
    public const MESSAGE = 'Connect a website integration to execute this action.';

    public function available(Action $action): bool
    {
        return false;
    }

    public function execute(Action $action): ExecutionResult
    {
        return ExecutionResult::blocked(self::MESSAGE);
    }

    public function rollback(Action $action): ExecutionResult
    {
        return ExecutionResult::blocked(self::MESSAGE);
    }
}
