<?php

declare(strict_types=1);

namespace App\Services\Crawler;

final class VerificationResult
{
    /** @param bool $inconclusive the site could not be checked reliably (network error, 5xx): nothing was concluded */
    public function __construct(
        public bool $success,
        public string $message,
        public bool $inconclusive = false,
    ) {}
}
