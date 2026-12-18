<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\LlmClient;
use Closure;

/**
 * Test double (guide §6.7). Never bound outside the testing environment. Queue answers with reply() / replyUsing(), or pick a failure
 * mode: timeout, rate_limited, server, auth. Every request is kept in $requests so tests can inspect the prompt.
 */
final class FakeLlmClient implements LlmClient
{
    /** @var list<LlmRequest> */
    public array $requests = [];

    /** @var list<string|Closure|LlmException> */
    private array $queue = [];

    private Closure|LlmException|null $default = null;

    public function reply(string|array $text): self
    {
        $this->queue[] = is_array($text) ? json_encode($text, JSON_UNESCAPED_UNICODE) : $text;

        return $this;
    }

    /** Answers every request (after the queue is empty) with the closure's result: fn (LlmRequest $r): string|array. */
    public function replyUsing(Closure $fn): self
    {
        $this->default = $fn;

        return $this;
    }

    public function fail(string $kind): self
    {
        $this->queue[] = new LlmException($kind, 'Fake failure: '.$kind);

        return $this;
    }

    public function failAlways(string $kind): self
    {
        $this->default = new LlmException($kind, 'Fake failure: '.$kind);

        return $this;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;
        $next = $this->queue !== [] ? array_shift($this->queue) : $this->default;
        if ($next instanceof Closure) {
            $next = $next($request);
            $next = is_array($next) ? json_encode($next, JSON_UNESCAPED_UNICODE) : $next;
        }
        if ($next instanceof LlmException) {
            throw $next;
        }
        if ($next === null) {
            throw new LlmException(LlmException::UNAVAILABLE, 'FakeLlmClient has no reply queued.');
        }

        return new LlmResponse((string) $next, intdiv(mb_strlen($request->user), 4), intdiv(mb_strlen((string) $next), 4), 'fake-model');
    }

    public function provider(): string
    {
        return 'fake';
    }

    public function configured(): bool
    {
        return true;
    }
}
