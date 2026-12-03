<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use RuntimeException;

/** Transport-level failure (no HTTP response): carries one of FetchResult::ERR_* as its code string. */
class FetchException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
