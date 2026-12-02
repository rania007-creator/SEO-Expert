<?php

declare(strict_types=1);

namespace App\Support;

final class Queues
{
    public const CRAWL = 'crawl';

    public const SYNC = 'sync';

    public const AI = 'ai';

    public const EXECUTION = 'execution';

    public const REPORTS = 'reports';

    public const DEFAULT = 'default';

    /** @return list<string> in worker priority order */
    public static function all(): array
    {
        return [self::EXECUTION, self::AI, self::CRAWL, self::SYNC, self::REPORTS, self::DEFAULT];
    }
}
