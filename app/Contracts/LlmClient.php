<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Ai\LlmException;
use App\Services\Ai\LlmRequest;
use App\Services\Ai\LlmResponse;

/** Provider-independent language-model client (guide M8.2). Adapters live in App\Services\Ai; tests bind FakeLlmClient. */
interface LlmClient
{
    /** @throws LlmException */
    public function complete(LlmRequest $request): LlmResponse;

    /** Short provider name stored with the usage record: openai, anthropic, fake, none. */
    public function provider(): string;

    /** Whether a provider is configured at all (false: every call would throw UNAVAILABLE). */
    public function configured(): bool;
}
