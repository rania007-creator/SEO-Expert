<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;

/** Progress record of the background generation of one project (queued, running, done, failed), kept in the cache for the page to poll. */
final class AiRun
{
    /** @param array<string, mixed> $extra */
    public static function set(int $projectId, string $status, string $message = '', array $extra = []): void
    {
        Cache::put(self::key($projectId), ['status' => $status, 'message' => $message, 'at' => now()->toIso8601String()] + $extra, now()->addDay());
    }

    /** @return array{status: string, message: string, at: string|null, created?: int, ai?: int, fallback?: int} */
    public static function get(int $projectId): array
    {
        $run = Cache::get(self::key($projectId));

        return is_array($run) ? $run : ['status' => 'idle', 'message' => '', 'at' => null];
    }

    /** A run is active unless it is older than 15 minutes (a lost worker must not block the button forever). */
    public static function active(int $projectId): bool
    {
        $run = self::get($projectId);

        return in_array($run['status'], ['queued', 'running'], true) && $run['at'] !== null && now()->diffInMinutes($run['at'], true) < 15;
    }

    private static function key(int $projectId): string
    {
        return 'ai-run:'.$projectId;
    }
}
