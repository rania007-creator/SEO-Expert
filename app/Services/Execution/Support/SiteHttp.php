<?php

declare(strict_types=1);

namespace App\Services\Execution\Support;

use App\Services\Crawler\SsrfGuard;
use App\Services\Crawler\UnsafeUrlException;
use App\Services\Execution\SiteException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The only way Module 10 talks to a website. Every request: goes only to the project's own domain (bare or `www.`), over https (http only in a
 * local environment), passes the crawler's SsrfGuard with the checked IP pinned, never follows redirects, verifies TLS and has timeouts.
 * Status codes become SiteException kinds with plain messages. The request log holds method, path and status only (no headers, no bodies).
 */
class SiteHttp
{
    /** @var list<string> */
    private array $log = [];

    /** @param array<string, string> $headers authentication headers (never logged) */
    public function __construct(
        private SsrfGuard $guard,
        private string $baseUrl,
        private string $domain,
        private array $headers = [],
        private ?RequestSigner $signer = null,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /** True when the address is on the project's domain (or its www. form) and uses an allowed scheme. */
    public static function allowedAddress(string $url, string $domain): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $bare = fn (string $h) => preg_replace('/^www\./', '', $h);
        if ($host === '' || $bare($host) !== $bare(strtolower($domain)) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return $scheme === 'https' || ($scheme === 'http' && app()->environment('local'));
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, $query, null);
    }

    /**
     * @param  array<string, scalar>  $query
     * @param  array<string, mixed>|null  $json
     * @return array<mixed>
     */
    public function send(string $method, string $path, array $query = [], ?array $json = null): array
    {
        $url = $this->url($path, $query);
        if (! self::allowedAddress($url, $this->domain)) {
            throw new SiteException(SiteException::UNSAFE, __('Requests may only go to the verified website over https.'));
        }
        try {
            $ips = $this->guard->assertSafe($url);
        } catch (UnsafeUrlException $e) {
            throw new SiteException(SiteException::UNSAFE, $e->getMessage());
        }

        $body = $json === null ? '' : (string) json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers = $this->headers + ['Accept' => 'application/json', 'User-Agent' => 'SEO-Expert-Execution/1.0'];
        if ($this->signer !== null) {
            $headers += $this->signer->headers($method, (string) parse_url($url, PHP_URL_PATH).(($q = parse_url($url, PHP_URL_QUERY)) ? '?'.$q : ''), $body);
        }
        $request = Http::withHeaders($headers)
            ->timeout((int) config('website_execution.timeout', 20))
            ->connectTimeout((int) config('website_execution.connect_timeout', 10))
            ->withOptions(['allow_redirects' => false, 'verify' => true] + $this->pin($url, $ips));
        if ($json !== null) {
            $request = $request->withBody($body, 'application/json');
        }

        $line = $method.' '.(string) parse_url($url, PHP_URL_PATH);
        try {
            $response = $request->send($method, $url);
        } catch (ConnectionException $e) {
            $timeout = str_contains(strtolower($e->getMessage()), 'timed out');
            $this->log[] = $line.' → '.($timeout ? 'timeout' : 'no connection');
            throw new SiteException($timeout ? SiteException::TIMEOUT : SiteException::CONNECTION, $timeout
                ? __('The website did not answer in time.')
                : __('The website could not be reached.'));
        }
        $this->log[] = $line.' → '.$response->status();

        return $this->decode($response);
    }

    /** @return list<string> */
    public function log(): array
    {
        return $this->log;
    }

    /** @param array<string, scalar> $query */
    private function url(string $path, array $query): string
    {
        $url = preg_match('~^https?://~i', $path) ? $path : $this->baseUrl.'/'.ltrim($path, '/');
        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return $url;
    }

    /** @return array<mixed> */
    private function decode(Response $r): array
    {
        $status = $r->status();
        $message = $this->siteMessage($r);
        if ($status >= 300 && $status < 400) {
            throw new SiteException(SiteException::INVALID, __('The website answered with a redirect (:s). Redirects are never followed: use the exact address.', ['s' => $status]));
        }
        match (true) {
            $status === 401 => throw new SiteException(SiteException::AUTH, __('The website refused the login. Check the user name and password or token.')),
            $status === 403 => throw new SiteException(SiteException::FORBIDDEN, __('The website user is not allowed to do this. :m', ['m' => $message])),
            $status === 404 => throw new SiteException(SiteException::NOT_FOUND, __('Not found on the website. :m', ['m' => $message])),
            $status === 409 || $status === 412 => throw new SiteException(SiteException::CONFLICT, __('The page changed on the website in the meantime, so nothing was written.')),
            $status === 429 => throw new SiteException(SiteException::RATE_LIMITED, __('The website asked to slow down (too many requests).')),
            $status >= 500 => throw new SiteException(SiteException::SERVER, __('The website had an error (:s).', ['s' => $status])),
            $status >= 400 => throw new SiteException(SiteException::INVALID, __('The website refused the request (:s). :m', ['s' => $status, 'm' => $message])),
            default => null,
        };
        if ($status === 204 || trim($r->body()) === '') {
            return [];
        }
        $data = json_decode($r->body(), true);
        if (! is_array($data)) {
            throw new SiteException(SiteException::INVALID, __('The website did not answer with JSON. Its API may be switched off or blocked by a security plugin.'));
        }

        return $data;
    }

    private function siteMessage(Response $r): string
    {
        $data = json_decode($r->body(), true);
        $m = is_array($data) ? (string) ($data['message'] ?? $data['error'] ?? '') : '';

        return mb_substr(trim(strip_tags($m)), 0, 200);
    }

    /**
     * @param  list<string>  $ips
     * @return array<int|string, mixed>
     */
    private function pin(string $url, array $ips): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($ips === [] || ! extension_loaded('curl') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return [];
        }
        $port = parse_url($url, PHP_URL_PORT) ?? (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80);
        $ip = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]];
    }
}
