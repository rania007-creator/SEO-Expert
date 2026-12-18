<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Admin\AdminUserService;
use Illuminate\Support\Facades\Cache;

/** Remembers which limiter keys a failed login created for an email, so an administrator can unlock the account (A-2). */
final class LoginThrottleTracker
{
    public static function remember(string $email, string $throttleKey): void
    {
        $cacheKey = AdminUserService::LOGIN_KEYS_PREFIX.sha1(mb_strtolower(trim($email)));
        $keys = (array) Cache::get($cacheKey, []);
        if (! in_array($throttleKey, $keys, true)) {
            $keys[] = $throttleKey;
            Cache::put($cacheKey, array_slice($keys, -20), now()->addDay());
        }
    }
}
