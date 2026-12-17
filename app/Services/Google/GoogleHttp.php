<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Models\Integration;
use App\Support\Sleeper;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Authorised JSON requests to Google with the error policy of the guide (M5.5):
 * 401 -> refresh the token once and retry; 403 -> permission error; 429/quota -> QuotaExceededException (retried later);
 * 5xx and network errors -> retried with backoff; anything that is not a JSON object -> malformed (skipped by the caller).
 */
class GoogleHttp
{
    private const ATTEMPTS = 3;

    public function __construct(private TokenManager $tokens, private Sleeper $sleeper) {}

    /**
     * @param  array<string, mixed>|null  $json  request body (POST) or null (GET)
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws GoogleApiException
     */
    public function request(Integration $integration, string $method, string $url, ?array $json = null, array $query = []): array
    {
        $refreshed = false;
        $force = false;

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            $token = $this->tokens->validAccessToken($integration, $force);
            $force = false;

            try {
                $pending = Http::withToken($token)->acceptJson()->timeout(60);
                $response = strtoupper($method) === 'GET' ? $pending->get($url, $query) : $pending->post($url.($query ? '?'.http_build_query($query) : ''), $json ?? []);
            } catch (ConnectionException) {
                if ($attempt < self::ATTEMPTS) {
                    $this->sleeper->sleepMs(1000 * $attempt);

                    continue;
                }

                throw new GoogleApiException('Google could not be reached.', 0, true);
            }

            $status = $response->status();
            if ($status === 401 && ! $refreshed) {
                $refreshed = true;
                $force = true;
                $attempt--;   // the refresh does not use up a retry

                continue;
            }
            if ($status === 401) {
                throw new GoogleApiException('Google rejected the saved sign-in.', 401);
            }
            if ($status === 429 || ($status === 403 && $this->isQuotaError($response))) {
                throw new QuotaExceededException((int) $response->header('Retry-After') ?: null);
            }
            if ($status === 403) {
                throw GoogleApiException::permission('this Google property');
            }
            if ($status >= 500) {
                if ($attempt < self::ATTEMPTS) {
                    $this->sleeper->sleepMs(1000 * (2 ** ($attempt - 1)));

                    continue;
                }

                throw new GoogleApiException('Google is temporarily unavailable.', $status, true);
            }
            if (! $response->successful()) {
                throw new GoogleApiException("Google rejected the request (HTTP {$status}).", $status);
            }

            $data = $response->json();
            if (! is_array($data)) {
                Log::warning('Google returned a payload that is not a JSON object.', ['integration_id' => $integration->id, 'url' => strtok($url, '?')]);

                throw new GoogleApiException('Google returned an unreadable answer.', $status);
            }

            return $data;
        }

        throw new GoogleApiException('Google could not be reached.', 0, true);
    }

    private function isQuotaError(Response $response): bool
    {
        $reason = (string) data_get($response->json(), 'error.errors.0.reason', '');
        $status = (string) data_get($response->json(), 'error.status', '');

        return in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded', 'dailyLimitExceeded'], true) || $status === 'RESOURCE_EXHAUSTED';
    }
}
