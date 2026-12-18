<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Back button of the administration area. A link into a deeper page carries `back` = the address of the page it left (filters,
 * search and pagination included). Only an absolute path inside /admin is accepted, so the parameter can never redirect elsewhere;
 * anything else falls back to the parent list page.
 */
final class AdminBack
{
    private const MAX_LENGTH = 1500;

    public static function url(Request $request, string $fallbackRoute, array $fallbackParams = []): string
    {
        $back = $request->query('back');
        if (is_string($back) && self::acceptable($back, $request)) {
            return $back;
        }

        return route($fallbackRoute, $fallbackParams);
    }

    /** The address of the current page, to put in the `back` parameter of a link that leaves it. */
    public static function here(): string
    {
        return request()->getRequestUri();
    }

    private static function acceptable(string $back, Request $request): bool
    {
        return strlen($back) <= self::MAX_LENGTH
            && str_starts_with($back, '/admin')
            && ! str_starts_with($back, '//')
            && ! str_contains($back, '\\')
            && ! preg_match('/[\x00-\x1f]/', $back)
            && parse_url($back, PHP_URL_HOST) === null
            && (parse_url($back, PHP_URL_PATH) ?: '') !== $request->getPathInfo();
    }
}
