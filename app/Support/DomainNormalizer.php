<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Turns user input like "https://www.Example.com/path" into a canonical
 * domain ("example.com") and base URL ("https://example.com").
 */
final class DomainNormalizer
{
    private const BLOCKED_TLDS = ['local', 'internal', 'test', 'localhost', 'invalid', 'example', 'lan', 'home', 'corp'];

    /** @return array{domain: string, base_url: string} */
    public static function normalize(string $input, ?bool $allowPrivate = null): array
    {
        $allowPrivate ??= (bool) config('seo.crawler.allow_private_hosts');
        $input = trim($input);

        if ($input === '' || preg_match('/\s/', $input)) {
            throw new InvalidArgumentException('Enter a valid website address.');
        }

        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $input)) {
            $withScheme = $input;
        } elseif (preg_match('/^(javascript|data|mailto|ftp|file|tel|view-source):/i', $input)) {
            throw new InvalidArgumentException('Only http and https website addresses are allowed.');
        } else {
            $withScheme = 'https://'.$input;
        }

        $parts = parse_url($withScheme);
        if ($parts === false || empty($parts['host'])) {
            throw new InvalidArgumentException('Enter a valid website address.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only http and https website addresses are allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('The website address must not contain a username or password.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $ipHost = trim($host, '[]');
        $isIp = filter_var($ipHost, FILTER_VALIDATE_IP) !== false || self::looksNumeric($host);

        if ($isIp || $host === 'localhost') {
            if (! $allowPrivate) {
                throw new InvalidArgumentException('IP addresses and localhost are not allowed. Use a public domain name.');
            }
            $port = $parts['port'] ?? null;
            $domain = $host.($port ? ':'.$port : '');
            $base = $scheme.'://'.$host.($port && ! self::isDefaultPort($scheme, $port) ? ':'.$port : '');

            return ['domain' => $domain, 'base_url' => $base];
        }

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : $host;
        if ($ascii === false || $ascii === '') {
            throw new InvalidArgumentException('Enter a valid website address.');
        }
        $host = strtolower($ascii);

        // Re-check on the canonical host: "www.127.0.0.1" or fullwidth digits only become an IP after the steps above.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false || self::looksNumeric($host) || $host === 'localhost') {
            if (! $allowPrivate) {
                throw new InvalidArgumentException('IP addresses and localhost are not allowed. Use a public domain name.');
            }
            $port = $parts['port'] ?? null;

            return [
                'domain' => $host.($port ? ':'.$port : ''),
                'base_url' => $scheme.'://'.$host.($port && ! self::isDefaultPort($scheme, $port) ? ':'.$port : ''),
            ];
        }

        if (strlen($host) > 253 || ! preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z0-9]([a-z0-9\-]{0,61}[a-z0-9])?$/', $host)) {
            throw new InvalidArgumentException('Enter a valid website domain such as example.com.');
        }

        $tld = substr($host, strrpos($host, '.') + 1);
        if (ctype_digit($tld)) {
            throw new InvalidArgumentException('Enter a valid website domain such as example.com.');
        }
        if (! $allowPrivate && in_array($tld, self::BLOCKED_TLDS, true)) {
            throw new InvalidArgumentException('Private or reserved domain endings (.local, .internal, .test) are not allowed.');
        }

        $port = $parts['port'] ?? null;
        $base = $scheme.'://'.$host.($port && ! self::isDefaultPort($scheme, $port) ? ':'.$port : '');
        $domain = $host.($port && ! self::isDefaultPort($scheme, $port) ? ':'.$port : '');

        return ['domain' => $domain, 'base_url' => $base];
    }

    private static function isDefaultPort(string $scheme, int $port): bool
    {
        return ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);
    }

    /** Catches 2130706433, 0x7f.1, 0177.0.0.1 style hosts. */
    private static function looksNumeric(string $host): bool
    {
        return (bool) preg_match('/^(0x[0-9a-f]+|[0-9]+)(\.(0x[0-9a-f]+|[0-9]+))*$/i', $host);
    }
}
