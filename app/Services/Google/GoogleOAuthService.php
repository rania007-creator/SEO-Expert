<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * OAuth 2.0 authorisation-code flow with Google (read-only scopes only).
 * The state parameter is a random single-use nonce bound server-side to the user and the project; it expires after 10 minutes.
 */
class GoogleOAuthService
{
    public const SCOPE_SEARCH_CONSOLE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public const SCOPE_ANALYTICS = 'https://www.googleapis.com/auth/analytics.readonly';

    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const STATE_TTL_MINUTES = 10;

    /** @return list<string> */
    public static function scopes(): array
    {
        return [self::SCOPE_SEARCH_CONSOLE, self::SCOPE_ANALYTICS];
    }

    public function isConfigured(): bool
    {
        return (string) config('services.google.client_id') !== '' && (string) config('services.google.client_secret') !== '';
    }

    /**
     * The URL Google sends the user back to. It must equal the redirect URI registered in Google Cloud exactly.
     * A value with an unresolved placeholder (for example "${APP_URL}/..." exported literally by a shell, which beats
     * .env and is never expanded) is repaired from the application URL; with no value the named route is used.
     */
    public function redirectUri(): string
    {
        $configured = trim((string) config('services.google.redirect_uri'));
        $configured = str_replace('${APP_URL}', rtrim((string) config('app.url'), '/'), $configured);

        return $configured !== '' && ! str_contains($configured, '${') ? $configured : route('google.callback');
    }

    public function authorizationUrl(User $user, Project $project): string
    {
        $nonce = Str::random(40);
        Cache::put($this->stateKey($nonce), ['user_id' => $user->getKey(), 'project_id' => $project->getKey()], now()->addMinutes(self::STATE_TTL_MINUTES));

        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => (string) config('services.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::scopes()),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Consumes the state (single use). Returns the project id it was issued for, or null when the state is unknown,
     * expired, already used, tampered with, or was issued to another user.
     */
    public function consumeState(string $state, User $user): ?int
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $state)) {
            return null;
        }
        $data = Cache::pull($this->stateKey($state));
        if (! is_array($data) || (int) ($data['user_id'] ?? 0) !== (int) $user->getKey()) {
            return null;
        }

        return (int) $data['project_id'];
    }

    /**
     * Exchanges the authorisation code for tokens.
     *
     * @return array{access_token: string, refresh_token: ?string, expires_in: int, scopes: list<string>}
     *
     * @throws GoogleApiException
     */
    public function exchangeCode(string $code): array
    {
        $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => (string) config('services.google.client_id'),
            'client_secret' => (string) config('services.google.client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        $json = $response->json();
        if (! $response->successful() || ! is_array($json) || empty($json['access_token'])) {
            // Only the short error code of Google's answer is kept; never the body.
            $code = is_array($json) && is_string($json['error'] ?? null) ? preg_replace('/[^a-z_]/', '', $json['error']) : 'unknown';

            throw new GoogleApiException("Google did not accept the sign-in ({$code}). Try connecting again.", $response->status());
        }

        return [
            'access_token' => (string) $json['access_token'],
            'refresh_token' => isset($json['refresh_token']) ? (string) $json['refresh_token'] : null,
            'expires_in' => (int) ($json['expires_in'] ?? 3600),
            'scopes' => array_values(array_filter(explode(' ', (string) ($json['scope'] ?? '')))),
        ];
    }

    /** Best effort: tells Google to invalidate the token. Failure is ignored (the local credentials are deleted anyway). */
    public function revoke(string $token): bool
    {
        try {
            return Http::asForm()->timeout(10)->post(self::REVOKE_URL, ['token' => $token])->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function stateKey(string $nonce): string
    {
        return 'google-oauth-state:'.$nonce;
    }
}
