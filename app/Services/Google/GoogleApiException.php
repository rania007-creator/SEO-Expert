<?php

declare(strict_types=1);

namespace App\Services\Google;

use RuntimeException;

/**
 * A failed Google call. The message is always safe to show and to log: it never contains tokens, URLs with
 * tokens or raw response bodies.
 */
class GoogleApiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly bool $retryable = false, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message, $status);
    }

    public static function permission(string $what): self
    {
        return new self("Google refused access to {$what}. The connected account may not have permission.", 403);
    }
}
