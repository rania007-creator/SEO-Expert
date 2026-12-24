<?php

declare(strict_types=1);

namespace App\Services\Execution\Support;

/**
 * Optional HMAC-SHA256 signature for the custom website API (docs/CUSTOM_API.md). Signed text:
 * "<timestamp>\n<METHOD>\n<path with query string>\n<sha256 hex of the raw body>". The website rejects old timestamps (replay window).
 */
final class RequestSigner
{
    public const TIMESTAMP_HEADER = 'X-SEO-Expert-Timestamp';

    public const SIGNATURE_HEADER = 'X-SEO-Expert-Signature';

    public function __construct(private string $secret) {}

    /** @return array<string, string> */
    public function headers(string $method, string $pathWithQuery, string $body, ?int $timestamp = null): array
    {
        $ts = $timestamp ?? now()->getTimestamp();

        return [self::TIMESTAMP_HEADER => (string) $ts, self::SIGNATURE_HEADER => self::signature($this->secret, $ts, $method, $pathWithQuery, $body)];
    }

    public static function signature(string $secret, int $timestamp, string $method, string $pathWithQuery, string $body): string
    {
        return hash_hmac('sha256', $timestamp."\n".strtoupper($method)."\n".$pathWithQuery."\n".hash('sha256', $body), $secret);
    }

    /** What the website does (reference implementation): correct signature and a timestamp inside the replay window. */
    public static function verify(string $secret, string $timestamp, string $signature, string $method, string $pathWithQuery, string $body, ?int $now = null, int $window = 300): bool
    {
        if (! ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > $window) {
            return false;
        }

        return hash_equals(self::signature($secret, (int) $timestamp, $method, $pathWithQuery, $body), $signature);
    }
}
