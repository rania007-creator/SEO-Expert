<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Enums\IntegrationStatus;
use App\Enums\Role;
use App\Models\Integration;
use App\Models\Project;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Access\ProjectAccess;
use Illuminate\Support\Facades\DB;

/** Builds the `$google` array that the Google Data page (resources/views/integrations/google) reads: everything except the heavy report data, which the explorer endpoints serve. */
class GooglePageData
{
    public function __construct(private GoogleIntegrationService $integrations, private GoogleOAuthService $oauth, private SearchExplorer $search, private AnalyticsExplorer $analytics, private ProjectAccess $access) {}

    /** @return array<string, mixed> */
    public function build(Project $project, User $user): array
    {
        $integration = $this->integrations->find($project);
        $role = $this->access->role($user, $project);
        $latestRun = $integration?->syncRuns()->latest('id')->first();
        $syncing = $latestRun?->isActive() ?? false;
        $bounds = $this->search->bounds($project);

        $hasData = $bounds !== null || $this->search->hasData($project);
        $state = $this->state($integration, $syncing, $hasData);
        $latest = now('UTC')->subDays((int) config('seo.sync.lag_days'))->toDateString();

        return [
            'project' => ['name' => $project->name, 'domain' => $project->domain, 'verified' => $project->isVerified()],
            'state' => $state,
            'configured' => $this->oauth->isConfigured(),
            'can' => [
                'connect' => $role?->atLeast(Role::Owner) ?? false,
                'sync' => $role?->atLeast(Role::SeoManager) ?? false,
            ],
            'hasData' => $hasData,
            'importedEmpty' => ! $hasData && ! $syncing && $latestRun?->status === SyncRun::SUCCESS,
            'hasGa' => $integration?->gaProperty() !== null,
            'hasGaData' => $this->analytics->hasData($project),
            'meta' => ['latest_date' => $bounds['latest'] ?? $latest, 'first_date' => $bounds['first'] ?? $latest, 'timezone_note' => 'Search Console dates are Pacific Time.'],
            'connection' => $this->connection($integration, $latestRun),
            'properties' => $this->properties($integration),
            'sync_runs' => $integration ? $integration->syncRuns()->latest('id')->limit(10)->get()->map(fn (SyncRun $r) => $this->run($r))->all() : [],
            'sync' => $this->progress($latestRun),
            'crawl_join' => $bounds ? $this->search->crawlProblems($project, now()->subDays(28)->toDateString(), $bounds['latest']) : [],
            'urls' => [
                'data' => route('google.data', $project),
                'rows' => route('google.rows', $project),
                'export' => route('google.export', $project),
                'status' => route('google.status', $project),
                'connect' => route('google.connect', $project),
                'sync' => route('google.sync', $project),
                'properties' => route('google.properties', $project),
                'refresh' => route('google.properties.refresh', $project),
                'disconnect' => route('google.disconnect', $project),
            ],
        ];
    }

    private function state(?Integration $integration, bool $syncing, bool $hasData): string
    {
        if ($integration === null || $integration->status === IntegrationStatus::Disconnected) {
            return 'not_connected';
        }
        if ($integration->status === IntegrationStatus::Revoked) {
            return 'revoked';
        }
        if (empty($integration->property_identifier)) {
            return 'needs_property';
        }
        if ($syncing && ! $hasData) {
            return 'syncing';
        }

        return $hasData ? ($syncing ? 'syncing_data' : 'connected') : 'no_data';
    }

    /** @return array<string, mixed> */
    private function connection(?Integration $integration, ?SyncRun $latestRun): array
    {
        if ($integration === null) {
            return ['connected_at' => null, 'gsc_property' => null, 'ga_property' => null, 'last_sync' => null, 'rows' => ['search' => 0, 'analytics' => 0], 'error' => null, 'scopes' => []];
        }
        $rows = ['search' => (int) DB::table('search_metrics')->where('project_id', $integration->project_id)->count(),
            'analytics' => (int) DB::table('analytics_metrics')->where('project_id', $integration->project_id)->count()];

        return [
            'account' => $integration->external_account,
            'connected_at' => $integration->connected_at?->toDateString(),
            'scopes' => array_map(fn ($s) => basename($s), $integration->scopes ?? []),
            'gsc_property' => $integration->property_identifier,
            'ga_property' => $integration->gaProperty(),
            'analytics_disabled' => (bool) ($integration->meta['analytics_disabled'] ?? false),
            'last_sync' => $integration->last_synced_at?->toDateTimeString(),
            'rows' => $rows,
            'error' => $integration->last_error,
            'revoked_error' => $integration->last_error ?: __('Google no longer accepts the saved sign-in. Syncing has stopped.'),
        ];
    }

    /** @return array{gsc: list<array<string, mixed>>, ga4: list<array<string, mixed>>} */
    private function properties(?Integration $integration): array
    {
        $p = $integration?->meta['properties'] ?? [];

        return ['gsc' => $p['gsc'] ?? [], 'ga4' => $p['ga4'] ?? []];
    }

    /** @return array<string, mixed> */
    private function run(SyncRun $r): array
    {
        return [
            'id' => $r->id,
            'started' => ($r->started_at ?? $r->created_at)?->toDateTimeString(),
            'range' => $r->from_date ? $r->from_date->toDateString().' → '.$r->to_date?->toDateString() : '—',
            'rows' => $r->rows_imported,
            'duration' => $r->started_at && $r->finished_at ? self::duration((int) $r->started_at->diffInSeconds($r->finished_at)) : '—',
            'status' => $r->status,
            'error' => $r->error,
            'type' => $r->type,
        ];
    }

    private static function duration(int $s): string
    {
        return $s < 60 ? $s.' s' : intdiv($s, 60).' m '.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT).' s';
    }

    /** @return array{active: bool, chunks_done: int, chunks_total: int, pct: int} */
    public function progress(?SyncRun $run): array
    {
        $active = $run?->isActive() ?? false;

        return ['active' => $active, 'chunks_done' => $run->chunks_done ?? 0, 'chunks_total' => $run->chunks_total ?? 0,
            'pct' => $run && $run->chunks_total > 0 ? (int) round($run->chunks_done / $run->chunks_total * 100) : 0];
    }
}
