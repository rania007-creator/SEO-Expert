<?php

declare(strict_types=1);

namespace App\Services\Crawler;

/** One HTTP response before redirect handling and charset conversion. */
final class RawResponse
{
    /** @param array<string, string> $headers lower-case name => value */
    public function __construct(
        public int $status,
        public array $headers = [],
        public string $body = '',
        public bool $truncated = false,
        public int $timeMs = 0,
        public ?int $declaredSize = null,
    ) {}
}
