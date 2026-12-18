<?php

declare(strict_types=1);

namespace App\Services\Keywords\Providers;

use App\Enums\IntegrationStatus;
use App\Models\Keyword;
use App\Models\Project;

/** Fills volume and difficulty of tracked keywords from the connected provider (M6.7). Stops cleanly on key or quota trouble and says why on the connection. */
class KeywordMetricsService
{
    public function __construct(private KeywordProviderManager $providers) {}

    /** @return array{updated: int, error: string|null} */
    public function enrich(Project $project): array
    {
        $connection = $this->providers->connection($project);
        $provider = $this->providers->forProject($project);
        if ($connection === null || $provider === null) {
            return ['updated' => 0, 'error' => null];
        }

        $stale = now()->subDays((int) config('seo.keywords.provider_stale_days'));
        $keywords = Keyword::query()->where('project_id', $project->id)->where('is_tracked', true)
            ->where(fn ($q) => $q->whereNull('provider_checked_at')->orWhere('provider_checked_at', '<', $stale))
            ->orderByDesc('current_impressions')->limit((int) config('seo.keywords.provider_max_per_run'))->get();

        $updated = 0;
        try {
            foreach ($keywords->chunk((int) config('seo.keywords.provider_batch')) as $chunk) {
                $found = $provider->metrics($chunk->pluck('normalized')->all(), $this->providers->country($project));
                foreach ($chunk as $k) {
                    $m = $found[$k->normalized] ?? null;
                    // A keyword the provider does not know keeps "not available"; it is only marked as checked.
                    $k->forceFill(['volume' => $m['volume'] ?? null, 'difficulty' => $m['difficulty'] ?? null, 'provider_checked_at' => now()])->save();
                    $updated += $m !== null ? 1 : 0;
                }
            }
        } catch (KeywordProviderException $e) {
            $connection->forceFill(['status' => $e->kind === 'auth' ? IntegrationStatus::Error : $connection->status, 'last_error' => $e->getMessage()])->save();

            return ['updated' => $updated, 'error' => $e->getMessage()];
        }
        $connection->forceFill(['status' => IntegrationStatus::Connected, 'last_error' => null, 'last_synced_at' => now()])->save();

        return ['updated' => $updated, 'error' => null];
    }
}
