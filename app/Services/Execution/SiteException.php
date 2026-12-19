<?php

declare(strict_types=1);

namespace App\Services\Execution;

use RuntimeException;

/** A problem with the connected website. `kind` drives the handling; temporary kinds may be retried, but only before a write. */
final class SiteException extends RuntimeException
{
    public const AUTH = 'auth';

    public const FORBIDDEN = 'forbidden';

    public const NOT_FOUND = 'not_found';

    public const RATE_LIMITED = 'rate_limited';

    public const SERVER = 'server';

    public const TIMEOUT = 'timeout';

    public const CONNECTION = 'connection';

    public const INVALID = 'invalid';

    public const UNSUPPORTED = 'unsupported';

    public const AMBIGUOUS = 'ambiguous';

    public const CONFLICT = 'conflict';

    public const UNSAFE = 'unsafe';

    private const TEMPORARY = [self::RATE_LIMITED, self::SERVER, self::TIMEOUT, self::CONNECTION];

    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }

    public function temporary(): bool
    {
        return in_array($this->kind, self::TEMPORARY, true);
    }
}
