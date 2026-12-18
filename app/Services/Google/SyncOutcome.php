<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Models\SyncRun;

/** Result of one sync: the recorded run, and (when Google asked to slow down) how many seconds to wait before retrying. */
final class SyncOutcome
{
    public function __construct(public readonly SyncRun $run, public readonly ?int $retryAfter = null) {}
}
