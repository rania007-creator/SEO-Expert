<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Real fetcher on top of Laravel's Http client. Never sends cookies or authorization headers, identifies itself
 * with the configured user agent, streams the body and stops reading at the size limit, and pins the connection
 * to the IP the SsrfGuard validated (CURLOPT_RESOLVE) so DNS cannot change between check and connect.
 */
class HttpClientFetcher extends AbstractFetcher
{
    protected function performRequest(string $url, array $resolvedIps, FetchOptions $options): RawResponse
    {
        $timeout = $options->timeout ?? (int) config('seo.crawler.timeout');
        $limit = $this->maxBodyBytes($options);

        $clientOptions = ['allow_redirects' => false, 'stream' => true, 'cookies' => false];
        $curl = $this->resolveOption($url, $resolvedIps);
        if ($curl !== []) {
            $clientOptions['curl'] = $curl;
        }

        $started = hrtime(true);
        try {
            $response = Http::withHeaders($options->headers + [
                'User-Agent' => (string) config('seo.crawler.user_agent'),
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ])
                ->timeout($timeout)
                ->connectTimeout(min($timeout, 10))
                ->withOptions($clientOptions)
                ->get($url);

            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            $truncated = false;
            while (! $stream->eof()) {
                $chunk = $stream->read(8192);
                if ($chunk === '') {
                    break;
                }
                $body .= $chunk;
                if (strlen($body) >= $limit) {
                    // More data than the limit: either the last chunk overshot it, or one more byte can still be read.
                    $truncated = strlen($body) > $limit || $stream->read(1) !== '';
                    $body = substr($body, 0, $limit);
                    break;
                }
            }
            $elapsed = (int) round((hrtime(true) - $started) / 1_000_000);

            $headers = [];
            foreach ($response->headers() as $name => $values) {
                $headers[strtolower($name)] = (string) ($values[0] ?? '');
            }
            $declared = isset($headers['content-length']) && ctype_digit($headers['content-length']) ? (int) $headers['content-length'] : null;

            return new RawResponse($response->status(), $headers, $body, $truncated, $elapsed, $truncated ? $declared : null);
        } catch (ConnectionException $e) {
            throw new FetchException($this->isTimeout($e) ? FetchResult::ERR_TIMEOUT : FetchResult::ERR_CONNECTION, $this->isTimeout($e) ? 'The request timed out.' : 'The server could not be reached.');
        } catch (Throwable $e) {
            if ($e instanceof FetchException) {
                throw $e;
            }
            // Not a plain network error: keep the details in the log (never shown to users).
            report($e);

            throw new FetchException($this->isTimeout($e) ? FetchResult::ERR_TIMEOUT : FetchResult::ERR_CONNECTION, 'The request failed: '.class_basename($e));
        }
    }

    /** @return array<int, mixed> */
    private function resolveOption(string $url, array $ips): array
    {
        if ($ips === [] || ! extension_loaded('curl')) {
            return [];
        }
        $parts = parse_url($url);
        $host = $parts['host'] ?? null;
        if ($host === null || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return [];
        }
        $port = $parts['port'] ?? (($parts['scheme'] ?? 'http') === 'https' ? 443 : 80);
        $ip = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];

        return [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]];
    }

    private function isTimeout(Throwable $e): bool
    {
        return stripos($e->getMessage(), 'timed out') !== false || stripos($e->getMessage(), 'cURL error 28') !== false;
    }
}
