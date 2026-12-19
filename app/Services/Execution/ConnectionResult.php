<?php

declare(strict_types=1);

namespace App\Services\Execution;

/** Outcome of "Test connection": never contains credentials. */
final class ConnectionResult
{
    /**
     * @param  array<string, mixed>  $details  site name, detected SEO plugin, helper plugin, supported fields, ...
     * @param  list<string>  $hints  what to fix, in plain words
     */
    public function __construct(public readonly bool $ok, public readonly string $message, public readonly array $details = [], public readonly array $hints = []) {}
}
