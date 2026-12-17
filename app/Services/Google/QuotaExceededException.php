<?php

declare(strict_types=1);

namespace App\Services\Google;

/** Google answered 429 (or a quota error): the work is retried later with a delay, not failed. */
class QuotaExceededException extends GoogleApiException
{
    public function __construct(?int $retryAfter = null)
    {
        parent::__construct('Google reported that the request quota is used up. The import continues automatically later.', 429, true, $retryAfter ?? 900);
    }
}
