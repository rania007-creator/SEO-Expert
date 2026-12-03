<?php

namespace Tests\Unit\Crawler;

use App\Services\Crawler\UrlNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M2.4: table-driven normalization cases (the config tracking list is needed, hence the app TestCase). */
class UrlNormalizerTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string|null, 2?: string|null}> input, expected, base */
    public static function cases(): array
    {
        return [
            // scheme / host / port
            'lowercase scheme and host' => ['HTTP://Example.COM/Path', 'http://example.com/Path'],
            'root gets a slash' => ['https://example.com', 'https://example.com/'],
            'default https port dropped' => ['https://example.com:443/a', 'https://example.com/a'],
            'default http port dropped' => ['http://example.com:80/a', 'http://example.com/a'],
            'other port kept' => ['http://example.com:8080/a', 'http://example.com:8080/a'],
            'https on port 80 is not default' => ['https://example.com:80/a', 'https://example.com:80/a'],
            'trailing dot on host' => ['https://example.com./x', 'https://example.com/x'],
            'www is kept (siteKey treats it as same site)' => ['https://www.example.com/', 'https://www.example.com/'],
            'surrounding whitespace' => ['  https://example.com/a  ', 'https://example.com/a'],
            'idn host to punycode' => ['https://bücher.example/', 'https://xn--bcher-kva.example/'],
            'ip host' => ['http://127.0.0.1:8081/x', 'http://127.0.0.1:8081/x'],
            // fragments and paths
            'fragment removed' => ['https://example.com/a#section', 'https://example.com/a'],
            'dot segment' => ['https://example.com/a/./b', 'https://example.com/a/b'],
            'dot dot segment' => ['https://example.com/a/b/../c', 'https://example.com/a/c'],
            'dot dot above root' => ['https://example.com/../../a', 'https://example.com/a'],
            'trailing dot dot' => ['https://example.com/a/b/..', 'https://example.com/a/'],
            'duplicate slashes' => ['https://example.com/a//b///c', 'https://example.com/a/b/c'],
            'trailing slash kept as found' => ['https://example.com/a/b/', 'https://example.com/a/b/'],
            'no trailing slash added' => ['https://example.com/a/b', 'https://example.com/a/b'],
            'path case is preserved' => ['https://example.com/About', 'https://example.com/About'],
            // percent encoding
            'space is encoded' => ['https://example.com/a b', 'https://example.com/a%20b'],
            'encoded space kept' => ['https://example.com/a%20b', 'https://example.com/a%20b'],
            'unreserved escape decoded' => ['https://example.com/%7Euser', 'https://example.com/~user'],
            'escape hex upper-cased' => ['https://example.com/a%2fb', 'https://example.com/a%2Fb'],
            // query string
            'empty query dropped' => ['https://example.com/a?', 'https://example.com/a'],
            'query on root' => ['https://example.com?x=1', 'https://example.com/?x=1'],
            'query params sorted' => ['https://example.com/?b=2&a=1', 'https://example.com/?a=1&b=2'],
            'utm params removed' => ['https://example.com/?utm_source=x&utm_medium=y&utm_campaign=z', 'https://example.com/'],
            'utm prefix is a wildcard' => ['https://example.com/?utm_anything=1&k=v', 'https://example.com/?k=v'],
            'uppercase tracking name removed' => ['https://example.com/?UTM_SOURCE=x&Gclid=1', 'https://example.com/'],
            'gclid fbclid msclkid removed' => ['https://example.com/p?gclid=1&fbclid=2&msclkid=3&keep=1', 'https://example.com/p?keep=1'],
            'mc_cid mc_eid ref removed' => ['https://example.com/p?mc_cid=1&mc_eid=2&ref=3&id=9', 'https://example.com/p?id=9'],
            'real params survive tracking removal' => ['https://example.com/p?z=1&utm_source=a&a=2', 'https://example.com/p?a=2&z=1'],
            // relative references (base = https://example.com/dir/page.html?x=1)
            'relative file' => ['foo.html', 'https://example.com/dir/foo.html', 'https://example.com/dir/page.html?x=1'],
            'relative parent' => ['../foo.html', 'https://example.com/foo.html', 'https://example.com/dir/page.html?x=1'],
            'relative dot' => ['./foo', 'https://example.com/dir/foo', 'https://example.com/dir/page.html?x=1'],
            'absolute path' => ['/abs', 'https://example.com/abs', 'https://example.com/dir/page.html?x=1'],
            'query only' => ['?q=1', 'https://example.com/dir/page.html?q=1', 'https://example.com/dir/page.html?x=1'],
            'fragment only is the page itself' => ['#top', 'https://example.com/dir/page.html?x=1', 'https://example.com/dir/page.html?x=1'],
            'protocol relative' => ['//cdn.example.com/x', 'https://cdn.example.com/x', 'https://example.com/dir/page.html'],
            'absolute url with base' => ['https://other.com/x', 'https://other.com/x', 'https://example.com/dir/page.html'],
            // rejected
            'mailto' => ['mailto:a@example.com', null],
            'tel' => ['tel:+123', null],
            'javascript' => ['javascript:void(0)', null],
            'data uri' => ['data:text/html,hi', null],
            'ftp' => ['ftp://example.com/file', null],
            'file' => ['file:///etc/passwd', null],
            'credentials' => ['https://user:pass@example.com/', null],
            'empty' => ['', null],
            'whitespace only' => ['   ', null],
            'no scheme and no base' => ['example.com/a', null],
            'host missing' => ['https:///path', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_normalize(string $input, ?string $expected, ?string $base = null): void
    {
        $this->assertSame($expected, UrlNormalizer::normalize($input, $base));
    }

    public function test_normalize_is_idempotent(): void
    {
        foreach (self::cases() as $case) {
            $input = $case[0];
            $once = UrlNormalizer::normalize($input, $case[2] ?? null);
            if ($once !== null) {
                $this->assertSame($once, UrlNormalizer::normalize($once), "not idempotent: $input");
            }
        }
    }

    public function test_configured_tracking_parameters_are_honoured(): void
    {
        config(['seo.crawler.tracking_params' => ['campaignid']]);

        $this->assertSame('https://example.com/?a=1', UrlNormalizer::normalize('https://example.com/?campaignid=7&a=1'));
        $this->assertSame('https://example.com/?ref=7', UrlNormalizer::normalize('https://example.com/?ref=7'), 'ref is no longer tracked when removed from the config list');
    }

    public function test_hash_is_sha1_of_the_normalized_url(): void
    {
        $this->assertSame(sha1('https://example.com/a'), UrlNormalizer::hash('https://example.com/a'));
        $this->assertSame(UrlNormalizer::hash('https://example.com/a'), UrlNormalizer::hash((string) UrlNormalizer::normalize('HTTPS://EXAMPLE.com/a#x')));
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function internalCases(): array
    {
        return [
            'same host' => ['https://example.com/a', 'example.com', true],
            'www and apex are the same site' => ['https://www.example.com/a', 'example.com', true],
            'apex when project stored with www stripped' => ['http://example.com/a', 'example.com', true],
            'http vs https is the same site' => ['http://example.com/', 'example.com', true],
            'subdomain is external' => ['https://blog.example.com/', 'example.com', false],
            'other domain' => ['https://other.com/', 'example.com', false],
            'lookalike suffix' => ['https://notexample.com/', 'example.com', false],
            'other port is another site' => ['https://example.com:8443/', 'example.com', false],
            'default port is the same' => ['https://example.com:443/', 'example.com', true],
            'private host with port' => ['http://127.0.0.1:8081/x', '127.0.0.1:8081', true],
            'private host other port' => ['http://127.0.0.1:9000/x', '127.0.0.1:8081', false],
            'garbage' => ['not a url at all', 'example.com', false],
        ];
    }

    #[DataProvider('internalCases')]
    public function test_is_internal(string $url, string $domain, bool $expected): void
    {
        $this->assertSame($expected, UrlNormalizer::isInternal($url, $domain));
    }

    public function test_resolve_returns_absolute_references_untouched(): void
    {
        $this->assertSame('https://x.com/a', UrlNormalizer::resolve('https://x.com/a', 'https://example.com/'));
        $this->assertNull(UrlNormalizer::resolve('foo', 'not-absolute'));
    }
}
