<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Enums\IntegrationStatus;
use App\Models\Integration;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Token lifecycle (FR-21). validAccessToken() returns a usable access token, refreshing it (once, under a cache lock so
 * parallel jobs never refresh twice) when it is missing or about to expire. invalid_grant marks the integration revoked.
 */
class TokenManager
{
    /** Refresh this many seconds before the token really expires. */
    private const MARGIN_SECONDS = 120;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @throws TokenRevokedException
     * @throws GoogleApiException
     */
    public function validAccessToken(Integration $integration, bool $force = false): string
    {
        $this->assertUsable($integration);

        if (! $force && $this->fresh($integration)) {
            return (string) $integration->credentials['access_token'];
        }

        try {
            return Cache::lock('google-token-refresh:'.$integration->id, 20)->block(15, function () use ($integration, $force) {
                // Another process may have refreshed while this one waited for the lock.
                $integration->refresh();
                $this->assertUsable($integration);
                if (! $force && $this->fresh($integration)) {
                    return (string) $integration->credentials['access_token'];
                }

                return $this->refresh($integration);
            });
        } catch (LockTimeoutException) {
            throw new GoogleApiException('Another token refresh is in progress. Try again shortly.', 0, true);
        }
    }

    private function assertUsable(Integration $integration): void
    {
        if ($integration->status === IntegrationStatus::Revoked) {
            throw new TokenRevokedException;
        }
        if ($integration->status === IntegrationStatus::Disconnected || empty($integration->credentials['refresh_token'] ?? null)) {
            throw new GoogleApiException('Google is not connected for this project.', 401);
        }
    }

    private function fresh(Integration $integration): bool
    {
        return ! empty($integration->credentials['access_token'] ?? null)
            && $integration->token_expires_at !== null
            && $integration->token_expires_at->gt(Clock::now()->addSeconds(self::MARGIN_SECONDS));
    }

    private function refresh(Integration $integration): string
    {
        $response = Http::asForm()->timeout(20)->post(GoogleOAuthService::TOKEN_URL, [
            'client_id' => (string) config('services.google.client_id'),
            'client_secret' => (string) config('services.google.client_secret'),
            'refresh_token' => (string) $integration->credentials['refresh_token'],
            'grant_type' => 'refresh_token',
        ]);
        $json = $response->json();
        $error = is_array($json) && is_string($json['error'] ?? null) ? preg_replace('/[^a-z_]/', '', $json['error']) : null;

        if ($error === 'invalid_grant') {
            $this->markRevoked($integration);

            throw new TokenRevokedException;
        }
        if (! $response->successful() || ! is_array($json) || empty($json['access_token'])) {
            throw new GoogleApiException('Google could not refresh the sign-in'.($error ? " ({$error})" : '').'.', $response->status(), $response->serverError() || $response->status() === 429);
        }

        $credentials = $integration->credentials;
        $credentials['access_token'] = (string) $json['access_token'];
        if (! empty($json['refresh_token'])) {
            $credentials['refresh_token'] = (string) $json['refresh_token'];
        }
        $integration->forceFill([
            'credentials' => $credentials,
            'token_expires_at' => Clock::now()->addSeconds((int) ($json['expires_in'] ?? 3600)),
            'status' => IntegrationStatus::Connected,
            'last_error' => null,
        ])->save();

        return $credentials['access_token'];
    }

    /** invalid_grant: stop syncing, remember why, leave the imported data alone. The alert itself is rendered by Module 11. */
    public function markRevoked(Integration $integration): void
    {
        $integration->forceFill([
            'status' => IntegrationStatus::Revoked,
            'last_error' => 'Google no longer accepts the saved sign-in (invalid_grant). Syncing has stopped.',
        ])->save();

        $this->audit->logSafely('integration.revoked', $integration->project, [], ['provider' => $integration->provider->value], ['reason' => 'invalid_grant'], $integration, actor: null);
    }
}
