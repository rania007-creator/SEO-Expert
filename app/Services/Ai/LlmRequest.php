<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** One provider-independent request: what to ask and the limits. No provider detail lives here. */
final readonly class LlmRequest
{
    public function __construct(
        public string $system,
        public string $user,
        public bool $json = true,
        public int $maxTokens = 1500,
        public float $temperature = 0.2,
        public int $timeoutSeconds = 60,
    ) {}
}
