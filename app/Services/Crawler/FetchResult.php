<?php

declare(strict_types=1);

namespace App\Services\Crawler;

/** Outcome of one fetch. HTTP errors are NOT exceptions: they are results with a status code. */
final class FetchResult
{
    public const ERR_TIMEOUT = 'timeout';

    public const ERR_CONNECTION = 'connection_failed';

    public const ERR_BLOCKED = 'blocked';

    public const ERR_REDIRECT_LOOP = 'redirect_loop';

    public const ERR_TOO_MANY_REDIRECTS = 'too_many_redirects';

    public const ERR_REDIRECT_BLOCKED = 'redirect_blocked';

    public const ERR_INVALID_REDIRECT = 'invalid_redirect';

    /**
     * @param  array<string, string>  $headers  lower-case name => value (first value)
     * @param  list<array{url: string, status: int}>  $redirectPath  every hop that redirected, in order
     */
    public function __construct(
        public string $requestedUrl,
        public string $finalUrl,
        public ?int $status = null,
        public array $headers = [],
        public string $body = '',
        public ?string $contentType = null,
        public int $sizeBytes = 0,
        public int $responseTimeMs = 0,
        public array $redirectPath = [],
        public ?string $error = null,
        public ?string $errorMessage = null,
        public bool $truncated = false,
    ) {}

    public static function failure(string $url, string $error, string $message, array $redirectPath = [], ?int $status = null, ?string $finalUrl = null): self
    {
        return new self($url, $finalUrl ?? $url, $status, [], '', null, 0, 0, $redirectPath, $error, $message);
    }

    /** A 2xx response was received. */
    public function ok(): bool
    {
        return $this->error === null && $this->status !== null && $this->status >= 200 && $this->status < 300;
    }

    public function failed(): bool
    {
        return $this->error !== null && $this->error !== self::ERR_REDIRECT_BLOCKED;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isHtml(): bool
    {
        $type = strtolower((string) $this->contentType);

        return str_contains($type, 'text/html') || str_contains($type, 'application/xhtml');
    }
}
