<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Contracts\HttpFetcher;

/**
 * Shared behaviour of the real and the fake fetcher (guide M2.3): SSRF check before EVERY hop, manual redirect
 * following with hop recording, loop detection and hop limit, body truncation, charset detection/conversion.
 * Subclasses only perform one raw request.
 */
abstract class AbstractFetcher implements HttpFetcher
{
    private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    public function __construct(protected ?SsrfGuard $guard = null) {}

    /**
     * @param  list<string>  $resolvedIps  validated by SsrfGuard (empty when no guard is configured)
     *
     * @throws FetchException
     */
    abstract protected function performRequest(string $url, array $resolvedIps, FetchOptions $options): RawResponse;

    public function fetch(string $url, ?FetchOptions $options = null): FetchResult
    {
        $options ??= new FetchOptions;
        $maxRedirects = $options->maxRedirects ?? (int) config('seo.crawler.max_redirects');

        $current = $url;
        $seen = [];
        $path = [];

        while (true) {
            try {
                $ips = $this->guard?->assertSafe($current) ?? [];
            } catch (UnsafeUrlException $e) {
                return FetchResult::failure($url, FetchResult::ERR_BLOCKED, $e->getMessage(), $path, finalUrl: $current);
            }

            $key = UrlNormalizer::normalize($current) ?? $current;
            if (isset($seen[$key])) {
                return FetchResult::failure($url, FetchResult::ERR_REDIRECT_LOOP, 'The URL redirects in a loop.', $path, $path[0]['status'], $current);
            }
            $seen[$key] = true;

            try {
                $raw = $this->performRequest($current, $ips, $options);
            } catch (FetchException $e) {
                return FetchResult::failure($url, $e->errorCode, $e->getMessage(), $path, finalUrl: $current);
            }

            $location = $raw->headers['location'] ?? null;
            if ($options->followRedirects && in_array($raw->status, self::REDIRECT_STATUSES, true) && $location !== null && $location !== '') {
                $path[] = ['url' => $current, 'status' => $raw->status];

                $next = UrlNormalizer::resolve($location, $current);
                $next = $next !== null ? (explode('#', $next, 2)[0]) : null;
                if ($next === null || ! preg_match('#^https?://#i', $next)) {
                    return FetchResult::failure($url, FetchResult::ERR_INVALID_REDIRECT, 'The redirect target is not a valid web address.', $path, $raw->status, $current);
                }
                if (count($path) > $maxRedirects) {
                    return FetchResult::failure($url, FetchResult::ERR_TOO_MANY_REDIRECTS, "More than {$maxRedirects} redirects.", $path, $path[0]['status'], $next);
                }
                if ($options->allowHop !== null && ! ($options->allowHop)($next)) {
                    return FetchResult::failure($url, FetchResult::ERR_REDIRECT_BLOCKED, 'The redirect leads somewhere that is not requested.', $path, $path[0]['status'], $next);
                }

                $current = $next;

                continue;
            }

            return $this->toResult($url, $current, $raw, $path);
        }
    }

    /** @param list<array{url: string, status: int}> $path */
    private function toResult(string $requested, string $final, RawResponse $raw, array $path): FetchResult
    {
        $contentType = $raw->headers['content-type'] ?? null;
        $body = $raw->body;

        // A gzip body (e.g. sitemap.xml.gz) must stay binary even if the server labels it as XML.
        if ($this->isTextual($contentType) && ! str_starts_with($body, "\x1f\x8b")) {
            $body = $this->toUtf8($body, $contentType);
        }

        return new FetchResult(
            requestedUrl: $requested,
            finalUrl: $final,
            status: $raw->status,
            headers: $raw->headers,
            body: $body,
            contentType: $contentType,
            sizeBytes: $raw->declaredSize ?? strlen($raw->body),
            responseTimeMs: $raw->timeMs,
            redirectPath: $path,
            truncated: $raw->truncated,
        );
    }

    private function isTextual(?string $contentType): bool
    {
        if ($contentType === null || $contentType === '') {
            return true;
        }
        $type = strtolower($contentType);

        return str_contains($type, 'text/') || str_contains($type, 'xml') || str_contains($type, 'json') || str_contains($type, 'html');
    }

    /** Charset order: Content-Type header, then <meta charset>, then UTF-8. */
    private function toUtf8(string $body, ?string $contentType): string
    {
        $charset = null;
        if ($contentType !== null && preg_match('/charset\s*=\s*"?([A-Za-z0-9_\-:.]+)/i', $contentType, $m)) {
            $charset = $m[1];
        }
        if ($charset === null) {
            $head = substr($body, 0, 4096);
            if (preg_match('/<meta[^>]+charset\s*=\s*["\']?\s*([A-Za-z0-9_\-:.]+)/i', $head, $m)) {
                $charset = $m[1];
            }
        }

        $charset = strtoupper($charset ?? 'UTF-8');
        if ($charset !== 'UTF-8' && $charset !== 'UTF8') {
            try {
                $converted = @mb_convert_encoding($body, 'UTF-8', $charset);
                if (is_string($converted)) {
                    return $converted;
                }
            } catch (\Throwable) {
                // unknown charset name: fall through to UTF-8 scrubbing
            }
        }

        return mb_check_encoding($body, 'UTF-8') ? $body : mb_scrub($body, 'UTF-8');
    }

    protected function maxBodyBytes(FetchOptions $options): int
    {
        return max(1, $options->maxBodyKb ?? (int) config('seo.crawler.max_body_kb')) * 1024;
    }
}
