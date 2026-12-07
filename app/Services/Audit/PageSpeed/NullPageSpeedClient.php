<?php

declare(strict_types=1);

namespace App\Services\Audit\PageSpeed;

use App\Contracts\PageSpeedClient;

/** Used when no PAGESPEED_API_KEY is configured. */
class NullPageSpeedClient implements PageSpeedClient
{
    public function enabled(): bool
    {
        return false;
    }

    public function analyze(string $url, string $strategy = 'mobile'): ?array
    {
        return null;
    }
}
