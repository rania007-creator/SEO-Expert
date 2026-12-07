<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Project;
use Illuminate\Http\Request;

/**
 * "Back" that follows where the user really came from. A link into a deeper page carries `back` = the address of the page it is on
 * (filters, search, pagination and issue type included). The deeper page validates it and uses it for its Back button, keeps it
 * through its own filters and pagination, and falls back to a fixed page when it is missing or not acceptable.
 *
 * No Referer header and no history are involved, so a refresh, a filter reload or a direct visit cannot send the user in circles.
 */
final class BackLink
{
    private const MAX_LENGTH = 1800;

    /** The address of the current page, to put in the `back` parameter of a link that leaves it. */
    public static function current(): string
    {
        $request = request();
        $uri = $request->getRequestUri();
        $project = $request->route('project');
        $valid = $project instanceof Project && self::requested($request, $project) !== null;

        if ($valid && strlen($uri) <= self::MAX_LENGTH) {
            return $uri;
        }
        if (! $request->query->has('back') && strlen($uri) <= self::MAX_LENGTH) {
            return $uri;
        }

        // An origin that is not acceptable is never passed on, and nested origins grow with every level:
        // the oldest one is dropped when the address would get too long.
        $path = (string) parse_url($uri, PHP_URL_PATH);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        if (! $valid || strlen($uri) > self::MAX_LENGTH) {
            unset($query['back']);
        }

        return $path.($query === [] ? '' : '?'.http_build_query($query));
    }

    /** The requested origin when it is a page of this project, otherwise null. */
    public static function requested(Request $request, Project $project): ?string
    {
        $back = $request->query('back');
        if (! is_string($back) || $back === '' || strlen($back) > self::MAX_LENGTH * 2) {
            return null;
        }
        // Relative addresses only: no scheme, host, protocol-relative or backslash tricks, no control characters.
        if ($back[0] !== '/' || str_starts_with($back, '//') || str_contains($back, chr(92)) || preg_match('/[\x00-\x1F\x7F]/', $back)) {
            return null;
        }
        $path = (string) parse_url($back, PHP_URL_PATH);

        return str_starts_with($path, "/projects/{$project->id}/") && ! str_contains($path, '..') ? $back : null;
    }

    /** The Back address: the requested origin, or the fixed fallback. */
    public static function resolve(Request $request, Project $project, string $fallback): string
    {
        return self::requested($request, $project) ?? $fallback;
    }

    /**
     * `back` as a query array for forms and links that stay on the same page (empty when there is none).
     *
     * @return array<string, string>
     */
    public static function carry(Request $request, Project $project): array
    {
        $back = self::requested($request, $project);

        return $back === null ? [] : ['back' => $back];
    }
}
