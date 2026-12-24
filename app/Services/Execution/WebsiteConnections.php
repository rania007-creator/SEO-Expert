<?php

declare(strict_types=1);

namespace App\Services\Execution;

use App\Enums\IntegrationProvider;
use App\Enums\IntegrationStatus;
use App\Models\Integration;
use App\Models\Project;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Execution\Contracts\SiteAdapter;
use Illuminate\Support\Facades\DB;

/**
 * The project's website connection, stored as one row of the existing `integrations` table (provider `wordpress` or `custom_api`; the
 * credentials column is encrypted by the model). One website connection per project: connecting one replaces the other, so two writers can
 * never undo each other's changes. Credentials are never returned, logged or audited.
 */
class WebsiteConnections
{
    public const PROVIDERS = [IntegrationProvider::Wordpress, IntegrationProvider::CustomApi];

    public function __construct(private AdapterFactory $factory, private AuditLogger $audit) {}

    public function find(Project $project): ?Integration
    {
        return Integration::query()->where('project_id', $project->id)->whereIn('provider', array_map(fn ($p) => $p->value, self::PROVIDERS))->latest('id')->first();
    }

    /** A connection that may be used to write (connected, and its last test passed). */
    public function active(Project $project): ?Integration
    {
        $i = $this->find($project);

        return $i !== null && $i->status === IntegrationStatus::Connected ? $i : null;
    }

    public function adapter(Integration $integration): SiteAdapter
    {
        return $this->factory->forIntegration($integration);
    }

    /**
     * Tests the details first; only a working connection is stored.
     *
     * @param  array<string, string>  $credentials
     */
    public function connect(Project $project, User $by, string $provider, string $address, array $credentials): ConnectionResult
    {
        $result = $this->factory->make($provider, $address, $credentials, $project)->testConnection();
        if (! $result->ok) {
            $this->audit->log('website.connection_failed', $project, [], ['provider' => $provider], ['reason' => $result->message]);

            return $result;
        }
        DB::transaction(function () use ($project, $by, $provider, $address, $credentials, $result) {
            Integration::query()->where('project_id', $project->id)->whereIn('provider', array_map(fn ($p) => $p->value, self::PROVIDERS))->delete();
            Integration::query()->create([
                'project_id' => $project->id, 'connected_by' => $by->id, 'provider' => $provider, 'status' => IntegrationStatus::Connected,
                'external_account' => $provider === IntegrationProvider::Wordpress->value ? mb_substr((string) ($credentials['username'] ?? ''), 0, 190) : null,
                'property_identifier' => rtrim($address, '/'), 'credentials' => $credentials, 'meta' => $result->details + ['tested_at' => now()->toIso8601String()],
                'connected_at' => now(), 'last_error' => null,
            ]);
        });
        $this->audit->log('website.connected', $project, [], ['provider' => $provider, 'address' => rtrim($address, '/')]);

        return $result;
    }

    public function test(Integration $integration): ConnectionResult
    {
        $result = $this->adapter($integration)->testConnection();
        $integration->forceFill([
            'status' => $result->ok ? IntegrationStatus::Connected : IntegrationStatus::Error,
            'last_error' => $result->ok ? null : mb_substr($result->message, 0, 1000),
            'meta' => ($result->ok ? $result->details : (array) $integration->meta) + ['tested_at' => now()->toIso8601String()],
        ])->save();
        $this->audit->log('website.tested', $integration->project, [], ['ok' => $result->ok]);

        return $result;
    }

    public function disconnect(Integration $integration, User $by): void
    {
        $project = $integration->project;
        $provider = $integration->provider->value;
        $integration->delete();
        $this->audit->log('website.disconnected', $project, ['provider' => $provider], [], [], null, $by);
    }
}
