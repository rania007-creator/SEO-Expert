<?php

declare(strict_types=1);

namespace App\Services\Keywords\Providers;

use RuntimeException;

/** A keyword-data provider problem with a message that is safe to show to the user (never contains the API key). kind: auth | quota | unavailable | invalid. */
class KeywordProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind = 'unavailable')
    {
        parent::__construct($message);
    }
}
