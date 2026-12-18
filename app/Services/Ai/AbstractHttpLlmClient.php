<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\LlmClient;
use App\Support\Sleeper;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Shared HTTP behaviour of the real adapters: timeouts, retry with back-off on 429 / 5xx / timeouts, and error mapping. The key comes
 * from configuration only and is never written to a log or an exception message.
 */
abstract class AbstractHttpLlmClient implements LlmClient
{
    public function __construct(protected Sleeper $sleeper) {}

    abstract protected function endpoint(): string;

    /** @return array<string, string> */
    abstract protected function headers(string $key): array;

    /** @return array<string, mixed> */
    abstract protected function payload(LlmRequest $request, string $model): array;

    abstract protected function parse(array $body, string $model): LlmResponse;

    public function configured(): bool
    {
        return $this->key() !== '' && $this->model() !== '';
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        if (! $this->configured()) {
            throw new LlmException(LlmException::UNAVAILABLE, 'No AI provider key or model is configured.');
        }
        $attempts = max(0, (int) config('seo.ai.max_retries')) + 1;
        for ($i = 1; $i <= $attempts; $i++) {
            try {
                return $this->once($request);
            } catch (LlmException $e) {
                if (! $e->retryable() || $i === $attempts) {
                    throw $e;
                }
                $this->sleeper->sleepMs(500 * (2 ** ($i - 1)));
            }
        }

        throw new LlmException(LlmException::SERVER, 'The AI provider failed.');
    }

    private function once(LlmRequest $request): LlmResponse
    {
        try {
            $response = Http::withHeaders($this->headers($this->key()))->acceptJson()->timeout($request->timeoutSeconds)->connectTimeout(10)
                ->post($this->endpoint(), $this->payload($request, $this->model()));
        } catch (ConnectionException) {
            throw new LlmException(LlmException::TIMEOUT, 'The AI provider did not answer in time.');
        }
        $this->guard($response);
        $body = $response->json();
        if (! is_array($body)) {
            throw new LlmException(LlmException::INVALID, 'The AI provider answered with something that is not JSON.');
        }

        return $this->parse($body, $this->model());
    }

    private function guard(Response $response): void
    {
        $s = $response->status();
        if ($s === 401 || $s === 403) {
            throw new LlmException(LlmException::AUTH, 'The AI provider rejected the API key.');
        }
        if ($s === 429) {
            throw new LlmException(LlmException::RATE_LIMITED, 'The AI provider is rate limiting requests.');
        }
        if ($s >= 500) {
            throw new LlmException(LlmException::SERVER, 'The AI provider is unavailable (HTTP '.$s.').');
        }
        if ($s >= 400) {
            throw new LlmException(LlmException::INVALID, 'The AI provider refused the request (HTTP '.$s.').');
        }
    }

    protected function key(): string
    {
        return (string) config('seo.ai.api_key');
    }

    protected function model(): string
    {
        return (string) config('seo.ai.model');
    }

    protected function base(string $default): string
    {
        return rtrim((string) (config('seo.ai.base_url') ?: $default), '/');
    }
}
