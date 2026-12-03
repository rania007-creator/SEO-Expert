<?php

declare(strict_types=1);

namespace App\Services\Crawler;

/**
 * In-memory website for tests (guide section 6.7). Behaves like the real fetcher (same redirect, loop, size and
 * charset handling, optional SSRF guard) but serves registered responses and records every request in $calls.
 * Unknown URLs answer 404.
 */
class FakeHttpFetcher extends AbstractFetcher
{
    /** @var array<string, array{status: int, headers: array<string, string>, body: string, error: string|null}> */
    private array $routes = [];

    /** @var list<string> every URL requested, in order (each redirect hop is one entry) */
    public array $calls = [];

    /** @var (\Closure(string, int): void)|null called with (url, request number) before each response is produced */
    public ?\Closure $onRequest = null;

    public function __construct(?SsrfGuard $guard = null)
    {
        parent::__construct($guard);
    }

    /** @param array<string, string> $headers */
    public function addPage(string $url, string $body, int $status = 200, array $headers = []): self
    {
        $headers = array_change_key_case($headers) + ['content-type' => 'text/html; charset=utf-8'];
        $this->routes[$this->key($url)] = ['status' => $status, 'headers' => $headers, 'body' => $body, 'error' => null];

        return $this;
    }

    public function addRedirect(string $url, string $to, int $status = 301): self
    {
        $this->routes[$this->key($url)] = ['status' => $status, 'headers' => ['location' => $to], 'body' => '', 'error' => null];

        return $this;
    }

    /** Simulates a transport failure (FetchResult::ERR_TIMEOUT / ERR_CONNECTION). */
    public function addError(string $url, string $errorCode = FetchResult::ERR_TIMEOUT): self
    {
        $this->routes[$this->key($url)] = ['status' => 0, 'headers' => [], 'body' => '', 'error' => $errorCode];

        return $this;
    }

    public function remove(string $url): self
    {
        unset($this->routes[$this->key($url)]);

        return $this;
    }

    public function wasRequested(string $url): bool
    {
        return in_array($this->key($url), array_map(fn ($u) => $this->key($u), $this->calls), true);
    }

    public function requestCount(): int
    {
        return count($this->calls);
    }

    protected function performRequest(string $url, array $resolvedIps, FetchOptions $options): RawResponse
    {
        $this->calls[] = $url;
        if ($this->onRequest !== null) {
            ($this->onRequest)($url, count($this->calls));
        }
        $route = $this->routes[$this->key($url)] ?? ['status' => 404, 'headers' => ['content-type' => 'text/html'], 'body' => '<html><body>Not Found</body></html>', 'error' => null];

        if ($route['error'] !== null) {
            throw new FetchException($route['error'], 'Simulated failure: '.$route['error']);
        }

        $body = $route['body'];
        $limit = $this->maxBodyBytes($options);
        $truncated = strlen($body) > $limit;
        $declared = $truncated ? strlen($body) : null;
        if ($truncated) {
            $body = substr($body, 0, $limit);
        }

        return new RawResponse($route['status'], $route['headers'], $body, $truncated, 5, $declared);
    }

    private function key(string $url): string
    {
        return UrlNormalizer::normalize($url) ?? $url;
    }
}
