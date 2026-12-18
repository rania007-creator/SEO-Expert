<?php

declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/** A provider failure in provider-independent words. The message never contains the API key or the prompt. */
class LlmException extends RuntimeException
{
    public const UNAVAILABLE = 'unavailable';   // no provider configured

    public const AUTH = 'auth';                 // key rejected

    public const RATE_LIMITED = 'rate_limited';

    public const TIMEOUT = 'timeout';

    public const SERVER = 'server';

    public const INVALID = 'invalid';           // the provider answered, but with something unusable

    public const BUDGET = 'budget';             // the project's daily request budget is used up (no request was sent)

    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }

    /** Whether asking again later can help. */
    public function retryable(): bool
    {
        return in_array($this->kind, [self::RATE_LIMITED, self::TIMEOUT, self::SERVER], true);
    }
}
