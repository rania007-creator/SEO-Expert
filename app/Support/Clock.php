<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/** Single source of "now" so date-dependent rules are testable via Carbon::setTestNow(). */
final class Clock
{
    public static function now(): Carbon
    {
        return Carbon::now('UTC');
    }

    public static function today(): Carbon
    {
        return self::now()->startOfDay();
    }

    public static function immutable(): CarbonImmutable
    {
        return CarbonImmutable::instance(self::now());
    }
}
