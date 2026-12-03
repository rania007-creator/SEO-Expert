<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use Closure;

/**
 * Server-side request forgery protection (guide M2.2). Call assertSafe() before EVERY outgoing request,
 * including each redirect hop and robots/sitemap fetches. Returns the validated IPs so the real fetcher can pin
 * the connection to them (CURLOPT_RESOLVE) and defeat DNS rebinding.
 */
class SsrfGuard
{
    /** @var list<string> */
    private const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
    ];

    /** @var list<string> */
    private const BLOCKED_V6 = [
        '::/128', '::1/128', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /** @param  (Closure(string): list<string>)|null  $resolver  host => IPs; defaults to real DNS (A + AAAA) */
    public function __construct(private ?Closure $resolver = null) {}

    /**
     * @return list<string> the resolved IPs (every one was checked)
     *
     * @throws UnsafeUrlException
     */
    public function assertSafe(string $url): array
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host']) || $parts['host'] === '') {
            throw new UnsafeUrlException('The address is not a valid URL.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('Only http and https addresses can be requested.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('Addresses with a username or password are not allowed.');
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($port, (array) config('seo.crawler.allowed_ports'), true)) {
            throw new UnsafeUrlException("Port {$port} is not allowed.");
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $host = rtrim($host, '.');
        if ($host === '') {
            throw new UnsafeUrlException('The address is not a valid URL.');
        }

        $ips = $this->hostToIps($host);
        $allowPrivate = (bool) config('seo.crawler.allow_private_hosts');

        foreach ($ips as $ip) {
            if (! $allowPrivate && ! self::isPublicIp($ip)) {
                throw new UnsafeUrlException('The address points to a private or reserved network and cannot be requested.');
            }
        }

        return $ips;
    }

    public function isSafe(string $url): bool
    {
        try {
            $this->assertSafe($url);

            return true;
        } catch (UnsafeUrlException) {
            return false;
        }
    }

    /** @return list<string> */
    private function hostToIps(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        // 2130706433, 0x7f.1, 0177.0.0.1 ... are all "127.0.0.1" to a connecting client.
        if (preg_match('/^(0x[0-9a-f]*|[0-9]+)(\.(0x[0-9a-f]*|[0-9]+))*$/i', $host)) {
            $ip = self::numericHostToIp($host);
            if ($ip === null) {
                throw new UnsafeUrlException('The address is not a valid host.');
            }

            return [$ip];
        }

        $ips = $this->resolver !== null ? ($this->resolver)($host) : self::resolveDns($host);
        $ips = array_values(array_unique(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false)));
        if ($ips === []) {
            throw new UnsafeUrlException('The host name could not be resolved.');
        }

        return $ips;
    }

    /** @return list<string> */
    private static function resolveDns(string $host): array
    {
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        foreach (is_array($records) ? $records : [] as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }
        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            $ips = is_array($v4) ? $v4 : [];
        }

        return array_values(array_filter($ips));
    }

    /** inet_aton semantics: 1-4 parts, each decimal, 0x-hex or 0-octal; the last part fills the remaining bytes. */
    public static function numericHostToIp(string $host): ?string
    {
        $parts = explode('.', $host);
        if (count($parts) > 4) {
            return null;
        }

        $numbers = [];
        foreach ($parts as $part) {
            if ($part === '') {
                return null;
            }
            if (preg_match('/^0x([0-9a-f]*)$/i', $part, $m)) {
                $numbers[] = $m[1] === '' ? 0 : (strlen($m[1]) > 8 ? null : hexdec($m[1]));
            } elseif (strlen($part) > 1 && $part[0] === '0') {
                $numbers[] = preg_match('/^[0-7]+$/', $part) && strlen($part) <= 12 ? octdec($part) : null;
            } else {
                $numbers[] = strlen($part) > 10 ? null : (int) $part;
            }
        }
        if (in_array(null, $numbers, true)) {
            return null;
        }

        $count = count($numbers);
        $value = 0;
        foreach ($numbers as $i => $n) {
            if ($i < $count - 1) {
                if ($n > 255) {
                    return null;
                }
                $value |= $n << (8 * (3 - $i));
            } else {
                if ($n >= 256 ** (5 - $count)) {
                    return null;
                }
                $value |= $n;
            }
        }

        return long2ip($value) ?: null;
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $binary = inet_pton($ip);
        if ($binary === false) {
            return false;
        }

        if (strlen($binary) === 16) {
            // IPv4-mapped (::ffff:a.b.c.d) and NAT64 (64:ff9b::a.b.c.d) addresses are judged by the IPv4 inside.
            if (str_starts_with($binary, str_repeat("\0", 10)."\xff\xff") || str_starts_with($binary, "\x00\x64\xff\x9b".str_repeat("\0", 8))) {
                return self::isPublicIp((string) inet_ntop(substr($binary, 12)));
            }
            // IPv4-compatible ::a.b.c.d (deprecated) is treated as unsafe.
            if (str_starts_with($binary, str_repeat("\0", 12))) {
                return false;
            }
            foreach (self::BLOCKED_V6 as $cidr) {
                if (self::inCidr($binary, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        foreach (self::BLOCKED_V4 as $cidr) {
            if (self::inCidr($binary, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private static function inCidr(string $binaryIp, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $netBinary = inet_pton($net);
        if ($netBinary === false || strlen($netBinary) !== strlen($binaryIp)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && substr($binaryIp, 0, $bytes) !== substr($netBinary, 0, $bytes)) {
            return false;
        }
        $remainder = $bits % 8;
        if ($remainder === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($binaryIp[$bytes]) & $mask) === (ord($netBinary[$bytes]) & $mask);
    }
}
