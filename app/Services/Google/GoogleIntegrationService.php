<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Contracts\GoogleAnalytics;
use App\Contracts\GoogleSearchConsole;
use App\Enums\IntegrationProvider;
use App\Enums\IntegrationStatus;
use App\Jobs\Google\SyncGoogleDataJob;
use App\Models\Integration;
use App\Models\Project;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Connection life cycle of the Google integration of one project: connect (OAuth callback), property lists and choice
 * (M5.4), sync requests, disconnect with keep/delete of imported data (M5.3).
 */
class GoogleIntegrationService
{
    public const PROVIDER = IntegrationProvider::GoogleSearchConsole;

    private const GSC_LEVELS_OK = ['siteOwner', 'siteFullUser', 'siteRestrictedUser'];

    public function __construct(
        private GoogleOAuthService $oauth,
        private GoogleSearchConsole $search,
        private GoogleAnalytics $analytics,
        private AuditLogger $audit,
    ) {}

    public function find(Project $project): ?Integration
    {
        return Integration::query()->where('project_id', $project->id)->where('provider', self::PROVIDER->value)->first();
    }

    /**
     * Stores the tokens of a successful OAuth callback (new connection or reconnect) and loads the property lists.
     *
     * @param  array{access_token: string, refresh_token: ?string, expires_in: int, scopes: list<string>}  $tokens
     *
     * @throws GoogleApiException when the account did not grant Search Console access
     */
    public function connect(Project $project, User $user, array $tokens): Integration
    {
        if (! in_array(GoogleOAuthService::SCOPE_SEARCH_CONSOLE, $tokens['scopes'], true)) {
            throw new GoogleApiException('Search Console access was not granted. Connect again and tick the Search Console permission.', 403);
        }

        $integration = $this->find($project) ?? new Integration(['project_id' => $project->id, 'provider' => self::PROVIDER]);
        $existing = $integration->credentials ?? [];
        $refresh = $tokens['refresh_token'] ?? ($existing['refresh_token'] ?? null);
        if (empty($refresh)) {
            throw new GoogleApiException('Google did not return a long-lived sign-in. Remove the app from your Google account permissions and connect again.', 400);
        }

        $reconnect = $integration->exists;
        $integration->forceFill([
            'status' => IntegrationStatus::Connected,
            'connected_by' => $user->id,
            'credentials' => ['access_token' => $tokens['access_token'], 'refresh_token' => $refresh],
            'scopes' => $tokens['scopes'],
            'token_expires_at' => Clock::now()->addSeconds($tokens['expires_in']),
            'connected_at' => Clock::now(),
            'last_error' => null,
        ])->save();

        $this->refreshProperties($integration);
        $this->audit->log($reconnect ? 'integration.reconnected' : 'integration.connected', $project, [], ['provider' => 'google', 'scopes' => $tokens['scopes']], [], $integration, $user);

        return $integration;
    }

    /**
     * Reads the property lists from Google into meta.properties. Failures keep the previous lists (the page then offers a retry).
     *
     * @throws GoogleApiException when the Search Console list cannot be read
     */
    public function refreshProperties(Integration $integration): Integration
    {
        $project = $integration->project;
        $gsc = array_map(fn (array $s) => $s + [
            'level_ok' => in_array($s['level'], self::GSC_LEVELS_OK, true),
            'mismatch' => ! self::propertyMatchesDomain($s['id'], $project->domain),
        ], $this->search->listSites($integration));

        $ga4 = [];
        if ($integration->hasScope(GoogleOAuthService::SCOPE_ANALYTICS)) {
            try {
                $ga4 = $this->analytics->listProperties($integration);
            } catch (GoogleApiException $e) {
                // Analytics is optional: its failure never blocks Search Console. The Analytics Admin API may simply be disabled.
                $ga4 = [];
            }
        }

        $meta = $integration->meta ?? [];
        $meta['properties'] = ['gsc' => $gsc, 'ga4' => $ga4, 'loaded_at' => Clock::now()->toDateTimeString()];

        // A saved property that this account cannot see any more is dropped (the owner must choose again).
        $update = ['meta' => $meta];
        if ($integration->property_identifier && ! in_array($integration->property_identifier, array_column($gsc, 'id'), true)) {
            $update['property_identifier'] = null;
        }
        $integration->forceFill($update)->save();

        return $integration;
    }

    /**
     * Saves the chosen properties (owner only; the caller authorises). A Search Console property must be listed for the
     * account, have a usable permission level and belong to the project's domain.
     *
     * @throws ValidationException
     */
    public function saveProperties(Integration $integration, User $user, string $gscProperty, ?string $gaProperty, bool $analyticsDisabled = false): Integration
    {
        $lists = $integration->meta['properties'] ?? ['gsc' => [], 'ga4' => []];
        $gsc = collect($lists['gsc'])->firstWhere('id', $gscProperty);
        if (! $gsc) {
            throw ValidationException::withMessages(['gsc_property' => __('Choose one of the properties listed for your Google account.')]);
        }
        if (! $gsc['level_ok']) {
            throw ValidationException::withMessages(['gsc_property' => __('Your Google account does not have enough access to this property.')]);
        }
        if ($gsc['mismatch']) {
            throw ValidationException::withMessages(['gsc_property' => __('This property does not match the project domain. Its data would not describe this website.')]);
        }
        $ga = null;
        if (! $analyticsDisabled && $gaProperty !== null && $gaProperty !== '') {
            $ga = collect($lists['ga4'])->firstWhere('id', $gaProperty);
            if (! $ga) {
                throw ValidationException::withMessages(['ga_property' => __('Choose one of the Analytics properties listed for your Google account.')]);
            }
        }

        $oldGsc = $integration->property_identifier;
        $oldGa = $integration->gaProperty()['id'] ?? null;
        $newGa = $ga['id'] ?? null;

        DB::transaction(function () use ($integration, $oldGsc, $oldGa, $newGa, $gscProperty, $ga, $analyticsDisabled) {
            // Data of another property would describe another website: it is replaced, never mixed.
            if ($oldGsc !== null && $oldGsc !== $gscProperty) {
                DB::table('search_metrics')->where('project_id', $integration->project_id)->delete();
                $integration->search_synced_through = null;
            }
            if ($oldGa !== null && $oldGa !== $newGa) {
                DB::table('analytics_metrics')->where('project_id', $integration->project_id)->delete();
                $integration->analytics_synced_through = null;
            }
            $meta = $integration->meta ?? [];
            $meta['ga_property'] = $ga ? ['id' => $ga['id'], 'name' => $ga['name']] : null;
            $meta['analytics_disabled'] = $analyticsDisabled;
            $integration->forceFill(['property_identifier' => $gscProperty, 'meta' => $meta])->save();
        });

        $this->audit->log('integration.properties_updated', $integration->project, ['gsc_property' => $oldGsc, 'ga_property' => $oldGa], ['gsc_property' => $gscProperty, 'ga_property' => $newGa], [], $integration, $user);

        return $integration;
    }

    /**
     * Queues a sync unless one is already queued or running. Returns the run that will do the work.
     */
    public function requestSync(Integration $integration, ?User $user, string $type = 'manual'): ?SyncRun
    {
        $active = $integration->syncRuns()->whereIn('status', [SyncRun::QUEUED, SyncRun::RUNNING])->latest('id')->first();
        if ($active && $active->isActive()) {
            return null;
        }

        $run = SyncRun::create(['integration_id' => $integration->id, 'project_id' => $integration->project_id, 'requested_by' => $user?->id, 'type' => $type, 'status' => SyncRun::QUEUED]);
        SyncGoogleDataJob::dispatch($integration->id, $run->id);

        return $run;
    }

    /**
     * Disconnect (owner only): revokes the token at Google (best effort), deletes the credentials, keeps or deletes the imported data.
     */
    public function disconnect(Integration $integration, User $user, bool $deleteData): void
    {
        $refresh = $integration->credentials['refresh_token'] ?? null;
        if (is_string($refresh) && $refresh !== '') {
            $this->oauth->revoke($refresh);
        }

        DB::transaction(function () use ($integration, $deleteData) {
            if ($deleteData) {
                DB::table('search_metrics')->where('project_id', $integration->project_id)->delete();
                DB::table('analytics_metrics')->where('project_id', $integration->project_id)->delete();
            }
            $integration->forceFill([
                'status' => IntegrationStatus::Disconnected,
                'credentials' => null,
                'token_expires_at' => null,
                'property_identifier' => null,
                'external_account' => null,
                'last_error' => null,
                'meta' => null,
                'search_synced_through' => $deleteData ? null : $integration->search_synced_through,
                'analytics_synced_through' => $deleteData ? null : $integration->analytics_synced_through,
            ])->save();
            // Queued work must not run after a disconnect.
            $integration->syncRuns()->whereIn('status', [SyncRun::QUEUED, SyncRun::RUNNING])->update(['status' => SyncRun::FAILED, 'error' => 'Google was disconnected.', 'finished_at' => Clock::now()]);
        });

        $this->audit->log('integration.disconnected', $integration->project, [], ['provider' => 'google', 'data' => $deleteData ? 'deleted' : 'kept'], [], $integration, $user);
    }

    /** Does a Search Console property describe this project's domain? (domain property, or a URL prefix on the domain or one of its sub-domains) */
    public static function propertyMatchesDomain(string $property, string $domain): bool
    {
        $host = preg_replace('#^sc-domain:#', '', $property);
        $host = preg_replace('#^https?://#i', '', (string) $host);
        $host = strtolower(preg_replace('#[/:?].*$#', '', (string) $host));
        $host = preg_replace('#^www\.#', '', $host);
        $domain = preg_replace('#^www\.#', '', strtolower($domain));

        return $host !== '' && ($host === $domain || str_ends_with($host, '.'.$domain) || str_ends_with($domain, '.'.$host));
    }
}
