<?php

declare(strict_types=1);

namespace App\Services\Crawler;

/**
 * Canonical absolute URLs for the crawler (guide M2.4).
 *
 * Policy: scheme/host lower-cased, fragments and default ports removed, dot-segments and duplicate slashes
 * collapsed, tracking parameters removed, remaining query parameters sorted, host in punycode. The path itself is
 * case-sensitive (as servers treat it) and a trailing slash is kept as found, except that the root is always "/".
 */
final class UrlNormalizer
{
    /** Schemes that never lead to a crawlable page. */
    private const SKIPPED = '/^\s*(mailto|tel|javascript|data|sms|ftp|file|blob|about|whatsapp|skype|callto):/i';

    /**
     * Absolute, normalized URL, or null when the reference is not a crawlable http(s) URL.
     *
     * @param  string|null  $base  absolute URL used to resolve relative references
     */
    public static function normalize(string $url, ?string $base = null): ?string
    {
        $url = trim($url);
        if ($url === '' || preg_match(self::SKIPPED, $url)) {
            return null;
        }
        // Control characters / whitespace inside a URL (tab, newline) are ignored by browsers.
        $url = preg_replace('/[\x00-\x1F\x7F]/', '', $url) ?? '';

        $absolute = $base !== null ? self::resolve($url, $base) : $url;
        if ($absolute === null) {
            return null;
        }

        $parts = parse_url($absolute);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = self::normalizeHost((string) $parts['host']);
        if ($host === null) {
            return null;
        }

        $port = $parts['port'] ?? null;
        $port = ($port === null || ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) ? '' : ':'.$port;

        $path = self::normalizePath($parts['path'] ?? '');
        $query = self::normalizeQuery($parts['query'] ?? '');

        return $scheme.'://'.$host.$port.$path.($query !== '' ? '?'.$query : '');
    }

    /** True when the link as written carries a tracking parameter (utm_*, gclid, ...) that normalize() removes. */
    public static function hasTrackingParams(string $href): bool
    {
        $query = parse_url(trim($href), PHP_URL_QUERY);
        if (! is_string($query) || $query === '') {
            return false;
        }
        $exact = array_map('strtolower', (array) config('seo.crawler.tracking_params'));
        foreach (explode('&', $query) as $pair) {
            $name = strtolower(urldecode(explode('=', $pair, 2)[0]));
            if ($name !== '' && (str_starts_with($name, 'utm_') || in_array($name, $exact, true))) {
                return true;
            }
        }

        return false;
    }

    public static function hash(string $normalizedUrl): string
    {
        return sha1($normalizedUrl);
    }

    /** RFC 3986 reference resolution; returns null when it cannot be resolved. */
    public static function resolve(string $reference, string $base): ?string
    {
        $reference = trim($reference);
        $baseParts = parse_url($base);
        if ($baseParts === false || ! isset($baseParts['scheme'], $baseParts['host'])) {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $reference)) {
            return $reference;
        }

        $origin = $baseParts['scheme'].'://'.$baseParts['host'].(isset($baseParts['port']) ? ':'.$baseParts['port'] : '');
        if (str_starts_with($reference, '//')) {
            return $baseParts['scheme'].':'.$reference;
        }

        $basePath = $baseParts['path'] ?? '/';
        $baseQuery = isset($baseParts['query']) ? '?'.$baseParts['query'] : '';

        if ($reference === '') {
            return $origin.$basePath.$baseQuery;
        }
        if ($reference[0] === '#') {
            return $origin.$basePath.$baseQuery;
        }
        if ($reference[0] === '?') {
            return $origin.$basePath.$reference;
        }
        if ($reference[0] === '/') {
            return $origin.$reference;
        }

        $dir = substr($basePath, 0, (int) strrpos($basePath, '/') + 1);

        return $origin.($dir === '' ? '/' : $dir).$reference;
    }

    /** "example.com" for https://www.example.com:443/ ; non-default ports are kept ("127.0.0.1:8081"). */
    public static function siteKey(string $urlOrDomain): ?string
    {
        $candidate = str_contains($urlOrDomain, '://') ? $urlOrDomain : 'http://'.$urlOrDomain;
        $parts = parse_url($candidate);
        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $host = self::normalizeHost((string) $parts['host']);
        if ($host === null) {
            return null;
        }
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        $scheme = strtolower($parts['scheme'] ?? 'http');
        $port = $parts['port'] ?? null;
        if ($port !== null && ! (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
            $host .= ':'.$port;
        }

        return $host;
    }

    /** www and apex are the same site. $siteDomain is the project's normalized domain. */
    public static function isInternal(string $url, string $siteDomain): bool
    {
        $key = self::siteKey($url);

        return $key !== null && $key === self::siteKey($siteDomain);
    }

    private static function normalizeHost(string $host): ?string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if ($host === '') {
            return null;
        }
        if (str_starts_with($host, '[')) {
            return filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? $host : null;
        }
        if (preg_match('/[^\x00-\x7F]/', $host)) {
            if (! function_exists('idn_to_ascii')) {
                return null;
            }
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii === false || $ascii === '') {
                return null;
            }
            $host = strtolower($ascii);
        }

        return preg_match('/^[a-z0-9]([a-z0-9\-_.]*[a-z0-9])?$/', $host) ? $host : null;
    }

    private static function normalizePath(string $path): string
    {
        if ($path === '') {
            return '/';
        }

        $path = self::normalizePercentEncoding($path);
        $path = preg_replace('#/{2,}#', '/', $path) ?? $path;

        $segments = explode('/', $path);
        $out = [];
        $last = count($segments) - 1;
        foreach ($segments as $i => $segment) {
            if ($segment === '.') {
                if ($i === $last) {
                    $out[] = '';
                }

                continue;
            }
            if ($segment === '..') {
                if (count($out) > 1) {
                    array_pop($out);
                }
                if ($i === $last) {
                    $out[] = '';
                }

                continue;
            }
            $out[] = $segment;
        }

        $result = implode('/', $out);
        if ($result === '' || $result[0] !== '/') {
            $result = '/'.$result;
        }

        return $result;
    }

    private static function normalizeQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }

        $trackingExact = array_map('strtolower', (array) config('seo.crawler.tracking_params'));
        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $name = strtolower(urldecode(explode('=', $pair, 2)[0]));
            if (str_starts_with($name, 'utm_') || in_array($name, $trackingExact, true)) {
                continue;
            }
            $pairs[] = self::normalizePercentEncoding($pair);
        }

        sort($pairs, SORT_STRING);

        return implode('&', $pairs);
    }

    /** Decodes unreserved characters, upper-cases other escapes and escapes raw bytes that are not allowed. */
    private static function normalizePercentEncoding(string $value): string
    {
        $value = preg_replace_callback('/%([0-9a-fA-F]{2})/', function (array $m) {
            $char = chr((int) hexdec($m[1]));

            return preg_match('/[A-Za-z0-9\-._~]/', $char) ? $char : '%'.strtoupper($m[1]);
        }, $value) ?? $value;

        return preg_replace_callback('/[^A-Za-z0-9\-._~!$&\'()*+,;=:@\/%?]/', fn (array $m) => rawurlencode($m[0]), $value) ?? $value;
    }
}
