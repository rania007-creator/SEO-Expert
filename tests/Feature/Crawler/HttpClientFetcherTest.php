<?php

namespace Tests\Feature\Crawler;

use App\Services\Crawler\FetchOptions;
use App\Services\Crawler\FetchResult;
use App\Services\Crawler\HttpClientFetcher;
use App\Services\Crawler\SsrfGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M2.3: the real fetcher, exercised through Http::fake() only (no network). */
class HttpClientFetcherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.crawler.allow_private_hosts' => false, 'seo.crawler.max_redirects' => 5]);
    }

    private function fetcher(array $ips = ['93.184.216.34']): HttpClientFetcher
    {
        return new HttpClientFetcher(new SsrfGuard(fn () => $ips));
    }

    public function test_successful_fetch_returns_status_headers_body_and_timing(): void
    {
        Http::fake(['https://example.com/page' => Http::response('<html>Hello</html>', 200, ['Content-Type' => 'text/html; charset=utf-8', 'X-Robots-Tag' => 'noindex'])]);

        $r = $this->fetcher()->fetch('https://example.com/page');

        $this->assertTrue($r->ok());
        $this->assertSame(200, $r->status);
        $this->assertSame('<html>Hello</html>', $r->body);
        $this->assertSame('text/html; charset=utf-8', $r->contentType);
        $this->assertSame('noindex', $r->header('X-Robots-Tag'));
        $this->assertSame(18, $r->sizeBytes);
        $this->assertSame([], $r->redirectPath);
        $this->assertSame('https://example.com/page', $r->finalUrl);
        $this->assertTrue($r->isHtml());
        $this->assertNull($r->error);
    }

    public function test_requests_carry_the_user_agent_and_never_cookies_or_credentials(): void
    {
        Http::fake(['*' => Http::response('ok')]);

        $this->fetcher()->fetch('https://example.com/');

        Http::assertSent(function (Request $request) {
            return $request->header('User-Agent')[0] === config('seo.crawler.user_agent')
                && ! $request->hasHeader('Cookie')
                && ! $request->hasHeader('Authorization');
        });
    }

    public function test_http_errors_are_results_not_exceptions(): void
    {
        Http::fake(['https://example.com/missing' => Http::response('nope', 404), 'https://example.com/boom' => Http::response('err', 503)]);

        $notFound = $this->fetcher()->fetch('https://example.com/missing');
        $error = $this->fetcher()->fetch('https://example.com/boom');

        $this->assertSame(404, $notFound->status);
        $this->assertFalse($notFound->ok());
        $this->assertNull($notFound->error);
        $this->assertSame(503, $error->status);
    }

    public function test_redirect_chain_is_followed_manually_and_every_hop_is_recorded(): void
    {
        Http::fake([
            'https://example.com/a' => Http::response('', 301, ['Location' => '/b']),
            'https://example.com/b' => Http::response('', 302, ['Location' => 'https://example.com/c']),
            'https://example.com/c' => Http::response('final', 200, ['Content-Type' => 'text/html']),
        ]);

        $r = $this->fetcher()->fetch('https://example.com/a');

        $this->assertSame(200, $r->status);
        $this->assertSame('https://example.com/c', $r->finalUrl);
        $this->assertSame('https://example.com/a', $r->requestedUrl);
        $this->assertSame([['url' => 'https://example.com/a', 'status' => 301], ['url' => 'https://example.com/b', 'status' => 302]], $r->redirectPath);
        Http::assertSentCount(3);
    }

    public function test_redirect_loop_is_detected(): void
    {
        Http::fake([
            'https://example.com/a' => Http::response('', 302, ['Location' => '/b']),
            'https://example.com/b' => Http::response('', 302, ['Location' => '/a']),
        ]);

        $r = $this->fetcher()->fetch('https://example.com/a');

        $this->assertSame(FetchResult::ERR_REDIRECT_LOOP, $r->error);
        $this->assertSame(302, $r->status);
        $this->assertCount(2, $r->redirectPath);
        Http::assertSentCount(2);
    }

    public function test_self_redirect_is_a_loop(): void
    {
        Http::fake(['https://example.com/a' => Http::response('', 301, ['Location' => 'https://example.com/a'])]);

        $this->assertSame(FetchResult::ERR_REDIRECT_LOOP, $this->fetcher()->fetch('https://example.com/a')->error);
    }

    public function test_too_many_redirects(): void
    {
        config(['seo.crawler.max_redirects' => 2]);
        Http::fake(['https://example.com/*' => fn (Request $r) => Http::response('', 302, ['Location' => '/'.((int) basename($r->url()) + 1)])]);

        $r = $this->fetcher()->fetch('https://example.com/1');

        $this->assertSame(FetchResult::ERR_TOO_MANY_REDIRECTS, $r->error);
        $this->assertCount(3, $r->redirectPath);
    }

    public function test_not_following_redirects_returns_the_redirect_response(): void
    {
        Http::fake(['https://example.com/a' => Http::response('', 301, ['Location' => '/b'])]);

        $r = $this->fetcher()->fetch('https://example.com/a', new FetchOptions(followRedirects: false));

        $this->assertSame(301, $r->status);
        $this->assertSame('/b', $r->header('location'));
        $this->assertSame([], $r->redirectPath);
        Http::assertSentCount(1);
    }

    public function test_a_veto_on_a_redirect_hop_stops_before_the_request(): void
    {
        Http::fake(['https://example.com/a' => Http::response('', 301, ['Location' => 'https://elsewhere.com/x'])]);

        $r = $this->fetcher()->fetch('https://example.com/a', new FetchOptions(allowHop: fn (string $url) => str_contains($url, 'example.com')));

        $this->assertSame(FetchResult::ERR_REDIRECT_BLOCKED, $r->error);
        $this->assertSame(301, $r->status);
        $this->assertSame('https://elsewhere.com/x', $r->finalUrl);
        $this->assertFalse($r->failed(), 'a vetoed redirect is not a failure');
        Http::assertSentCount(1);
    }

    public function test_a_redirect_to_a_private_address_is_blocked_before_it_is_requested(): void
    {
        Http::fake(['https://example.com/a' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/'])]);

        $r = $this->fetcher()->fetch('https://example.com/a');

        $this->assertSame(FetchResult::ERR_BLOCKED, $r->error);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '169.254'));
    }

    public function test_a_redirect_to_a_host_that_resolves_privately_is_blocked(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://internal.example.net/'])]);
        $guard = new SsrfGuard(fn (string $host) => $host === 'internal.example.net' ? ['10.0.0.9'] : ['93.184.216.34']);

        $r = (new HttpClientFetcher($guard))->fetch('https://example.com/start');

        $this->assertSame(FetchResult::ERR_BLOCKED, $r->error);
        Http::assertSentCount(1);
    }

    public function test_the_starting_url_is_checked_too(): void
    {
        Http::fake();

        $r = $this->fetcher()->fetch('http://127.0.0.1:8080/admin');

        $this->assertSame(FetchResult::ERR_BLOCKED, $r->error);
        Http::assertNothingSent();
    }

    public function test_invalid_redirect_location(): void
    {
        Http::fake(['https://example.com/a' => Http::response('', 302, ['Location' => 'javascript:alert(1)'])]);

        $this->assertSame(FetchResult::ERR_INVALID_REDIRECT, $this->fetcher()->fetch('https://example.com/a')->error);
    }

    public function test_a_redirect_without_location_is_a_normal_response(): void
    {
        Http::fake(['https://example.com/a' => Http::response('', 302)]);

        $r = $this->fetcher()->fetch('https://example.com/a');

        $this->assertSame(302, $r->status);
        $this->assertNull($r->error);
    }

    public function test_large_bodies_are_truncated_at_the_limit(): void
    {
        Http::fake(['*' => Http::response(str_repeat('a', 5000), 200, ['Content-Type' => 'text/html'])]);

        $r = $this->fetcher()->fetch('https://example.com/', new FetchOptions(maxBodyKb: 1));

        $this->assertTrue($r->truncated);
        $this->assertSame(1024, strlen($r->body));
    }

    public function test_the_configured_limit_applies_by_default(): void
    {
        config(['seo.crawler.max_body_kb' => 2]);
        Http::fake(['*' => Http::response(str_repeat('b', 10000), 200, ['Content-Type' => 'text/html'])]);

        $this->assertSame(2048, strlen($this->fetcher()->fetch('https://example.com/')->body));
    }

    public function test_small_bodies_are_not_marked_truncated(): void
    {
        Http::fake(['*' => Http::response('tiny', 200, ['Content-Type' => 'text/html'])]);

        $this->assertFalse($this->fetcher()->fetch('https://example.com/')->truncated);
    }

    public function test_charset_from_the_header_is_converted_to_utf8(): void
    {
        Http::fake(['*' => Http::response("<p>caf\xE9</p>", 200, ['Content-Type' => 'text/html; charset=ISO-8859-1'])]);

        $this->assertSame('<p>café</p>', $this->fetcher()->fetch('https://example.com/')->body);
    }

    public function test_charset_from_a_meta_tag_is_used_when_the_header_has_none(): void
    {
        Http::fake(['*' => Http::response("<html><head><meta charset=\"windows-1252\"></head><body>caf\xE9 \x93hi\x94</body></html>", 200, ['Content-Type' => 'text/html'])]);

        $body = $this->fetcher()->fetch('https://example.com/')->body;

        $this->assertStringContainsString('café “hi”', $body);
    }

    public function test_invalid_utf8_without_a_declared_charset_is_repaired(): void
    {
        Http::fake(['*' => Http::response("<p>bad \xFF byte</p>", 200, ['Content-Type' => 'text/html'])]);

        $this->assertTrue(mb_check_encoding($this->fetcher()->fetch('https://example.com/')->body, 'UTF-8'));
    }

    public function test_unknown_charset_falls_back_without_crashing(): void
    {
        Http::fake(['*' => Http::response('<p>text</p>', 200, ['Content-Type' => 'text/html; charset=klingon-9'])]);

        $this->assertSame('<p>text</p>', $this->fetcher()->fetch('https://example.com/')->body);
    }

    public function test_binary_bodies_are_left_untouched(): void
    {
        $binary = "\x1f\x8b\x08\x00\xff\xfe";
        Http::fake(['*' => Http::response($binary, 200, ['Content-Type' => 'application/x-gzip'])]);

        $this->assertSame($binary, $this->fetcher()->fetch('https://example.com/sitemap.xml.gz')->body);
    }

    public function test_timeouts_become_a_result_with_an_error_code(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 15000 milliseconds'));

        $r = $this->fetcher()->fetch('https://example.com/slow');

        $this->assertSame(FetchResult::ERR_TIMEOUT, $r->error);
        $this->assertNull($r->status);
        $this->assertTrue($r->failed());
    }

    public function test_connection_failures_become_a_result_with_an_error_code(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to example.com port 443'));

        $this->assertSame(FetchResult::ERR_CONNECTION, $this->fetcher()->fetch('https://example.com/')->error);
    }

    public function test_the_error_message_does_not_leak_internal_details(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to 10.1.2.3 port 443'));

        $this->assertStringNotContainsString('10.1.2.3', (string) $this->fetcher()->fetch('https://example.com/')->errorMessage);
    }
}
