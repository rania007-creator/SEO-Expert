<?php

namespace Tests\Unit;

use App\Support\DomainNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainNormalizerTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function validInputs(): array
    {
        return [
            'plain domain' => ['example.com', 'example.com', 'https://example.com'],
            'https with www and path' => ['https://www.Example.com/path', 'example.com', 'https://example.com'],
            'http keeps scheme' => ['http://example.com', 'example.com', 'http://example.com'],
            'uppercase' => ['HTTPS://EXAMPLE.COM', 'example.com', 'https://example.com'],
            'trailing slash' => ['https://example.com/', 'example.com', 'https://example.com'],
            'trailing dot' => ['example.com.', 'example.com', 'https://example.com'],
            'default https port dropped' => ['https://example.com:443', 'example.com', 'https://example.com'],
            'default http port dropped' => ['http://example.com:80', 'example.com', 'http://example.com'],
            'query and fragment ignored' => ['https://example.com/a?b=1#c', 'example.com', 'https://example.com'],
            'subdomain kept' => ['https://blog.example.com', 'blog.example.com', 'https://blog.example.com'],
            'www only stripped once' => ['www.www.example.com', 'www.example.com', 'https://www.example.com'],
            'surrounding spaces' => ['  example.com  ', 'example.com', 'https://example.com'],
            'idn to punycode' => ['https://bücher.de', 'xn--bcher-kva.de', 'https://xn--bcher-kva.de'],
            'hyphen in label' => ['my-site.co.uk', 'my-site.co.uk', 'https://my-site.co.uk'],
            'non default port kept' => ['https://example.com:8443', 'example.com:8443', 'https://example.com:8443'],
        ];
    }

    #[DataProvider('validInputs')]
    public function test_valid_inputs_are_normalized(string $input, string $domain, string $base): void
    {
        $result = DomainNormalizer::normalize($input, false);

        $this->assertSame($domain, $result['domain']);
        $this->assertSame($base, $result['base_url']);
    }

    /** @return array<string, array{0: string}> */
    public static function invalidInputs(): array
    {
        return [
            'empty' => [''],
            'only spaces' => ['   '],
            'ip v4' => ['http://192.168.1.10'],
            'ip v4 public' => ['https://8.8.8.8'],
            'ip v6' => ['http://[::1]'],
            'decimal ip' => ['http://2130706433'],
            'hex ip' => ['http://0x7f000001'],
            'localhost' => ['http://localhost'],
            'localhost port' => ['http://localhost:3000'],
            'local tld' => ['http://intranet.local'],
            'internal tld' => ['http://api.internal'],
            'test tld' => ['https://shop.test'],
            'credentials' => ['https://user:pass@example.com'],
            'user only' => ['https://user@example.com'],
            'ftp scheme' => ['ftp://example.com'],
            'javascript scheme' => ['javascript:alert(1)'],
            'file scheme' => ['file:///etc/passwd'],
            'data scheme' => ['data:text/html,hi'],
            'no tld' => ['https://intranet'],
            'spaces inside' => ['exa mple.com'],
            'underscore' => ['https://bad_name.com'],
            'leading hyphen' => ['https://-bad.com'],
            'double dot' => ['https://a..com'],
            'just scheme' => ['https://'],
            'www prefixed ipv4' => ['https://www.127.0.0.1'],
            'www prefixed private ip' => ['http://www.10.0.0.1'],
            'www prefixed metadata ip' => ['http://www.169.254.169.254'],
            'www prefixed hex ip' => ['http://www.0x7f.1'],
            'fullwidth digits ip' => ["http://\u{FF11}\u{FF12}\u{FF17}.\u{FF10}.\u{FF10}.\u{FF11}"],
            'ideographic dots ip' => ["http://127\u{3002}0\u{3002}0\u{3002}1"],
            'numeric tld' => ['https://example.123'],
            'www localhost' => ['http://www.localhost'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_inputs_are_rejected(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);

        DomainNormalizer::normalize($input, false);
    }

    public function test_private_hosts_are_accepted_only_when_allowed(): void
    {
        $result = DomainNormalizer::normalize('http://127.0.0.1:8081', true);

        $this->assertSame('127.0.0.1:8081', $result['domain']);
        $this->assertSame('http://127.0.0.1:8081', $result['base_url']);
        $this->assertSame('localhost', DomainNormalizer::normalize('http://localhost', true)['domain']);
        $this->assertSame('shop.test', DomainNormalizer::normalize('https://shop.test', true)['domain']);
    }

    public function test_private_flag_defaults_to_config(): void
    {
        config(['seo.crawler.allow_private_hosts' => false]);
        $this->expectException(InvalidArgumentException::class);

        DomainNormalizer::normalize('http://127.0.0.1');
    }

    public function test_overlong_domain_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DomainNormalizer::normalize(str_repeat('a', 64).'.com', false);
    }
}
