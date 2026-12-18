<?php

declare(strict_types=1);

namespace App\Services\Actions;

use RuntimeException;

/** A status change (or decision) that the Action Center rules do not allow. The message is safe to show to the user. */
class InvalidTransition extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus = 409)
    {
        parent::__construct($message);
    }
}
