<?php

namespace Tests\Unit\Crawler;

use App\Services\Crawler\SsrfGuard;
use App\Services\Crawler\UnsafeUrlException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M2.2 / TC-25: nothing private, reserved or odd is ever requested. */
class SsrfGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.crawler.allow_private_hosts' => false]);
    }

    private function guard(array $ips = ['93.184.216.34']): SsrfGuard
    {
        return new SsrfGuard(fn (string $host) => $ips);
    }

    /** @return array<string, array{0: string}> */
    public static function blockedIps(): array
    {
        return array_map(fn ($ip) => [$ip], [
            'loopback' => '127.0.0.1', 'loopback range' => '127.255.255.254', 'this network' => '0.0.0.0', 'this network 0.1.2.3' => '0.1.2.3',
            '10/8' => '10.0.0.1', '10/8 top' => '10.255.255.255', '172.16/12 low' => '172.16.0.1', '172.16/12 high' => '172.31.255.255',
            '192.168/16' => '192.168.1.1', 'link local' => '169.254.1.1', 'cloud metadata' => '169.254.169.254', 'CGNAT low' => '100.64.0.1',
            'CGNAT high' => '100.127.255.255', 'documentation' => '192.0.2.5', 'benchmark' => '198.18.0.1', 'multicast' => '224.0.0.1',
            'reserved' => '240.0.0.1', 'broadcast' => '255.255.255.255', 'ipv6 loopback' => '::1', 'ipv6 unspecified' => '::',
            'ipv6 unique local' => 'fc00::1', 'ipv6 unique local fd' => 'fd12:3456::1', 'ipv6 link local' => 'fe80::1',
            'ipv6 multicast' => 'ff02::1', 'ipv6 documentation' => '2001:db8::1', 'mapped loopback' => '::ffff:127.0.0.1',
            'mapped private' => '::ffff:10.0.0.1', 'mapped metadata' => '::ffff:169.254.169.254', 'nat64 private' => '64:ff9b::192.168.0.1',
        ]);
    }

    #[DataProvider('blockedIps')]
    public function test_private_and_reserved_ips_are_not_public(string $ip): void
    {
        $this->assertFalse(SsrfGuard::isPublicIp($ip), $ip);
    }

    /** @return array<string, array{0: string}> */
    public static function publicIps(): array
    {
        return array_map(fn ($ip) => [$ip], [
            'example' => '93.184.216.34', 'google dns' => '8.8.8.8', '172.15 is public' => '172.15.0.1', '172.32 is public' => '172.32.0.1',
            '100.63 is public' => '100.63.255.255', '100.128 is public' => '100.128.0.1', 'ipv6 public' => '2606:4700:4700::1111',
            'mapped public' => '::ffff:8.8.8.8',
        ]);
    }

    #[DataProvider('publicIps')]
    public function test_public_ips_are_public(string $ip): void
    {
        $this->assertTrue(SsrfGuard::isPublicIp($ip), $ip);
    }

    public function test_a_public_host_is_accepted_and_its_ips_returned(): void
    {
        $this->assertSame(['93.184.216.34'], $this->guard()->assertSafe('https://example.com/page'));
    }

    /** @return array<string, array{0: string}> */
    public static function unsafeUrls(): array
    {
        return array_map(fn ($u) => [$u], [
            'loopback literal' => 'http://127.0.0.1/', 'private literal' => 'http://10.1.2.3/admin', 'metadata' => 'http://169.254.169.254/latest/meta-data/',
            'ipv6 loopback' => 'http://[::1]/', 'ipv6 mapped' => 'http://[::ffff:7f00:1]/', 'decimal ip' => 'http://2130706433/', 'hex ip' => 'http://0x7f000001/',
            'dotted hex' => 'http://0x7f.0x0.0x0.0x1/', 'octal ip' => 'http://0177.0.0.1/', 'short ip' => 'http://127.1/', 'zero' => 'http://0/',
            'cgnat' => 'http://100.64.0.5/', 'ftp scheme' => 'ftp://example.com/', 'file scheme' => 'file:///etc/passwd', 'gopher' => 'gopher://example.com/',
            'javascript' => 'javascript:alert(1)', 'credentials' => 'https://user:pass@example.com/', 'user only' => 'https://user@example.com/',
            'ssh port' => 'http://example.com:22/', 'mysql port' => 'http://example.com:3306/', 'smtp port' => 'http://example.com:25/',
            'redis port' => 'http://example.com:6379/', 'no host' => 'http:///path', 'garbage' => 'not a url',
        ]);
    }

    #[DataProvider('unsafeUrls')]
    public function test_unsafe_urls_are_rejected(string $url): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard()->assertSafe($url);
    }

    public function test_a_host_whose_dns_answer_contains_any_private_address_is_rejected(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard(['93.184.216.34', '10.0.0.7'])->assertSafe('https://rebind.example.com/');
    }

    public function test_a_host_resolving_to_localhost_is_rejected(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard(['127.0.0.1'])->assertSafe('https://innocent.example.com/');
    }

    public function test_a_host_resolving_to_a_private_ipv6_is_rejected(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard(['2606:4700:4700::1111', 'fd00::5'])->assertSafe('https://v6.example.com/');
    }

    public function test_an_unresolvable_host_is_rejected(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard([])->assertSafe('https://does-not-exist.example.com/');
    }

    public function test_allowed_ports_are_accepted(): void
    {
        foreach (['http://example.com/', 'https://example.com/', 'http://example.com:8080/', 'https://example.com:8443/', 'http://example.com:80/'] as $url) {
            $this->assertNotEmpty($this->guard()->assertSafe($url), $url);
        }
    }

    public function test_extra_ports_from_config_are_accepted(): void
    {
        config(['seo.crawler.allowed_ports' => [80, 443, 8081]]);

        $this->assertNotEmpty($this->guard()->assertSafe('http://example.com:8081/'));
    }

    public function test_allow_private_hosts_disables_only_the_ip_check(): void
    {
        config(['seo.crawler.allow_private_hosts' => true]);

        $this->assertSame(['127.0.0.1'], $this->guard()->assertSafe('http://127.0.0.1/'));
        $this->assertNotEmpty($this->guard(['10.0.0.1'])->assertSafe('https://intranet.example.com/'));

        foreach (['ftp://127.0.0.1/', 'http://user:pw@127.0.0.1/', 'http://127.0.0.1:22/', 'file:///etc/passwd'] as $url) {
            try {
                $this->guard()->assertSafe($url);
                $this->fail("still unsafe with private hosts allowed: $url");
            } catch (UnsafeUrlException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_is_safe_never_throws(): void
    {
        $this->assertTrue($this->guard()->isSafe('https://example.com/'));
        $this->assertFalse($this->guard()->isSafe('http://127.0.0.1/'));
    }

    public function test_numeric_host_conversion(): void
    {
        $this->assertSame('127.0.0.1', SsrfGuard::numericHostToIp('2130706433'));
        $this->assertSame('127.0.0.1', SsrfGuard::numericHostToIp('0x7f000001'));
        $this->assertSame('127.0.0.1', SsrfGuard::numericHostToIp('0177.0.0.1'));
        $this->assertSame('127.0.0.1', SsrfGuard::numericHostToIp('127.1'));
        $this->assertSame('10.0.0.1', SsrfGuard::numericHostToIp('10.1'));
        $this->assertNull(SsrfGuard::numericHostToIp('256.1.1.1'));
        $this->assertNull(SsrfGuard::numericHostToIp('1.2.3.4.5'));
        $this->assertNull(SsrfGuard::numericHostToIp('09.1.1.1'), 'invalid octal');
    }
}
