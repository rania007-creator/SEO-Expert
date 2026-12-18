<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\LlmClient;

/** Bound when no provider is configured: every call fails with UNAVAILABLE, so the pipeline uses its rule-based fallback. */
final class UnconfiguredLlmClient implements LlmClient
{
    public function complete(LlmRequest $request): LlmResponse
    {
        throw new LlmException(LlmException::UNAVAILABLE, 'No AI provider is configured.');
    }

    public function provider(): string
    {
        return 'none';
    }

    public function configured(): bool
    {
        return false;
    }
}
