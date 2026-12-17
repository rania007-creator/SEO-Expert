<?php

declare(strict_types=1);

namespace App\Services\Keywords\Providers;

use App\Contracts\KeywordDataProvider;
use App\Enums\IntegrationProvider;
use App\Enums\IntegrationStatus;
use App\Models\Integration;
use App\Models\Keyword;
use App\Models\Project;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Clock;

/**
 * The optional keyword-data provider of a project (M6.7). The API key is stored encrypted in `integrations` (never rendered, logged or returned);
 * only one of Semrush / Ahrefs is connected at a time. Without a connection every "volume / difficulty" figure is simply not available.
 */
class KeywordProviderManager
{
    public const PROVIDERS = ['semrush' => IntegrationProvider::Semrush, 'ahrefs' => IntegrationProvider::Ahrefs];

    /** The provider instance used in the testing environment; tests configure it (bound as a singleton by the service provider). */
    public ?FakeKeywordDataProvider $fake = null;

    public function __construct(private AuditLogger $audit) {}

    public function connection(Project $project): ?Integration
    {
        return Integration::query()->where('project_id', $project->id)->whereIn('provider', array_map(fn ($p) => $p->value, self::PROVIDERS))->first();
    }

    /** The usable provider, or null when none is connected (or the stored key was rejected). */
    public function forProject(Project $project): ?KeywordDataProvider
    {
        $c = $this->connection($project);
        if ($c === null || $c->status !== IntegrationStatus::Connected || empty($c->credentials['api_key'])) {
            return null;
        }

        return $this->make($c->provider->value, (string) $c->credentials['api_key']);
    }

    public function make(string $provider, string $key): KeywordDataProvider
    {
        if ($this->fake !== null) {
            return $this->fake;
        }

        return $provider === 'ahrefs' ? new AhrefsProvider($key) : new SemrushProvider($key);
    }

    /** Checks the key with a tiny request, then stores it encrypted. @throws KeywordProviderException when the key does not work */
    public function connect(Project $project, User $user, string $provider, string $key): Integration
    {
        $this->make($provider, $key)->metrics(['seo'], $this->country($project));

        $this->connection($project)?->delete();
        $integration = Integration::create([
            'project_id' => $project->id, 'connected_by' => $user->id, 'provider' => self::PROVIDERS[$provider], 'status' => IntegrationStatus::Connected,
            'credentials' => ['api_key' => $key], 'connected_at' => Clock::now(),
        ]);
        $this->audit->log('keyword_provider.connected', $project, [], ['provider' => $provider], [], $integration, $user);

        return $integration;
    }

    public function disconnect(Project $project): void
    {
        $c = $this->connection($project);
        if ($c === null) {
            return;
        }
        $this->audit->log('keyword_provider.disconnected', $project, ['provider' => $c->provider->value], [], [], $c);
        $c->delete();
        // Figures that came from the provider are removed with the connection: they can no longer be refreshed or verified.
        Keyword::query()->where('project_id', $project->id)->update(['volume' => null, 'difficulty' => null, 'provider_checked_at' => null]);
    }

    /** Two-letter lower-case country for provider calls ("us" when the project has none). */
    public function country(Project $project): string
    {
        $c = strtolower(trim((string) $project->country));

        return preg_match('/^[a-z]{2}$/', $c) ? $c : 'us';
    }
}
