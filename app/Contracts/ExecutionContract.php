<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Action;
use App\Services\Actions\ExecutionResult;

/**
 * Applies an approved action to a website (guide M9.6). The Action Center only talks to this contract; a website integration (Module 10) provides
 * the real implementation. Implementations must keep the previous value (`$action->current_value` is the stored copy) and must never throw for a
 * failed write: return ExecutionResult::failure() instead.
 */
interface ExecutionContract
{
    /** True when this action can really be applied now (an integration is connected and supports the action type). */
    public function available(Action $action): bool;

    public function execute(Action $action): ExecutionResult;

    public function rollback(Action $action): ExecutionResult;
}
