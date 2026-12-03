<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class LastOwnerException extends RuntimeException
{
    public function __construct(string $message = 'A project must always have at least one Account Owner.')
    {
        parent::__construct($message);
    }
}
