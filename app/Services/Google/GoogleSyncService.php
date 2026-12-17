<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Contracts\GoogleAnalytics;
use App\Contracts\GoogleSearchConsole;
use App\Enums\IntegrationStatus;
use App\Models\Integration;
use App\Models\SyncRun;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Incremental import of Search Console and Analytics data (guide M5.7).
 *
 * The newest imported day of each source is stored on the integration and only advances after a whole chunk was
 * written, so a failed chunk is retried by the next run. Rows are upserted on their unique key: overlapping days update
 * in place, running the sync twice never duplicates anything. Every run is recorded in sync_runs.
 */
class GoogleSyncService
{
    /** Analytics reports: kind => [dimensions, organic filter]. Metrics are fixed (see MetricNormalizer::analyticsRows). */
    private const GA_REPORTS = [
        'total' => [['date'], true],
        'landing' => [['date', 'landingPage'], true],
        'source' => [['date', 'sessionSourceMedium'], true],
        'channel' => [['date', 'sessionDefaultChannelGroup'], false],
    ];

    private const GA_METRICS = ['sessions', 'totalUsers', 'engagedSessions', 'engagementRate', 'keyEvents'];

    private const SEARCH_DIMENSIONS = ['date', 'query', 'page', 'country', 'device'];

    public function __construct(private GoogleSearchConsole $search, private GoogleAnalytics $analytics) {}

    /** May this integration be synced right now? Unverified or deactivated projects, revoked or unconfigured connections are paused. */
    public function canSync(Integration $integration): bool
    {
        $project = $integration->project;

        return $project !== null && $project->isVerified() && $project->deactivated_at === null
            && $integration->isActive() && ! empty($integration->property_identifier);
    }

    public function sync(Integration $integration, ?SyncRun $run = null, string $type = 'auto'): SyncOutcome
    {
        $integration->refresh();
        $now = Clock::immutable();
        $cfg = (array) config('seo.sync');
        $plans = [
            'search' => SyncWindow::plan($integration->search_synced_through ? CarbonImmutable::parse($integration->search_synced_through->toDateString()) : null, $now, (int) $cfg['backfill_days'], (int) $cfg['overlap_days'], (int) $cfg['chunk_days'], (int) $cfg['lag_days'], (int) $cfg['max_backfill_days']),
            'analytics' => $integration->gaProperty() && $integration->hasScope(GoogleOAuthService::SCOPE_ANALYTICS)
                ? SyncWindow::plan($integration->analytics_synced_through ? CarbonImmutable::parse($integration->analytics_synced_through->toDateString()) : null, $now, (int) $cfg['backfill_days'], (int) $cfg['overlap_days'], (int) $cfg['chunk_days'], (int) $cfg['lag_days'], (int) $cfg['max_backfill_days'])
                : [],
        ];
        $all = array_merge($plans['search'], $plans['analytics']);

        $isFirst = $integration->search_synced_through === null;
        $run ??= new SyncRun(['integration_id' => $integration->id, 'project_id' => $integration->project_id]);
        $run->fill([
            'type' => $isFirst ? 'backfill' : ($type === 'manual' ? 'manual' : 'incremental'),
            'status' => SyncRun::RUNNING,
            'from_date' => $all ? min(array_column($all, 'from')) : null,
            'to_date' => $all ? max(array_column($all, 'to')) : null,
            'chunks_total' => count($all), 'chunks_done' => 0, 'rows_search' => 0, 'rows_analytics' => 0, 'rows_imported' => 0,
            'error' => null, 'started_at' => $now->toDateTimeString(), 'finished_at' => null,
        ])->save();

        $started = microtime(true);
        $error = null;
        $retryAfter = null;
        $stop = false;

        foreach (['search' => 'syncSearchChunk', 'analytics' => 'syncAnalyticsChunk'] as $source => $method) {
            foreach ($plans[$source] as $chunk) {
                if ($stop) {
                    break 2;
                }
                try {
                    $rows = $this->{$method}($integration, $chunk);
                    $integration->forceFill([$source.'_synced_through' => $this->later($integration->{$source.'_synced_through'}, $chunk['to'])])->save();
                    $run->forceFill(['chunks_done' => $run->chunks_done + 1, 'rows_'.$source => $run->{'rows_'.$source} + $rows, 'rows_imported' => $run->rows_imported + $rows])->save();
                } catch (TokenRevokedException $e) {
                    $error = $e->getMessage();
                    $stop = true;
                } catch (QuotaExceededException $e) {
                    $error = $e->getMessage();
                    $retryAfter = $e->retryAfter;
                    $stop = true;
                } catch (GoogleApiException $e) {
                    $error = ucfirst($source === 'search' ? 'Search Console' : 'Analytics').' range '.$chunk['from'].' to '.$chunk['to'].': '.$e->getMessage();
                    $retryAfter = $e->retryable ? 600 : null;
                    if ($e->status === 403) {
                        $integration->forceFill(['status' => IntegrationStatus::Error, 'last_error' => $e->getMessage()])->save();
                    }

                    // This source stops at the failed chunk (it resumes there next time); the other source still runs.
                    continue 2;
                } catch (Throwable $e) {
                    report($e);
                    $error = 'Unexpected error while importing '.$chunk['from'].' to '.$chunk['to'].'. The details are in the application log.';

                    continue 2;
                }
            }
        }

        $status = $error === null ? SyncRun::SUCCESS : ($run->chunks_done > 0 ? SyncRun::PARTIAL : SyncRun::FAILED);
        $run->forceFill(['status' => $status, 'error' => $error === null ? null : mb_substr($error, 0, 500), 'finished_at' => Clock::now()->toDateTimeString()])->save();

        $integration->refresh();
        if ($integration->status !== IntegrationStatus::Revoked) {
            $update = ['last_error' => $error === null ? null : mb_substr($error, 0, 500)];
            if ($run->chunks_done > 0 || $error === null) {
                $update['last_synced_at'] = Clock::now();
            }
            if ($error === null && $integration->status === IntegrationStatus::Error) {
                $update['status'] = IntegrationStatus::Connected;
            }
            $integration->forceFill($update)->save();
        }
        Log::info('Google sync finished', ['integration_id' => $integration->id, 'status' => $status, 'rows' => $run->rows_imported, 'seconds' => round(microtime(true) - $started, 1)]);

        return new SyncOutcome($run, $retryAfter);
    }

    /** @param array{from: string, to: string} $chunk */
    private function syncSearchChunk(Integration $integration, array $chunk): int
    {
        $property = (string) $integration->property_identifier;
        $rows = 0;
        $pageSize = (int) config('seo.sync.page_size');

        // Main report: one request series per chunk, paged with startRow until exhausted.
        for ($start = 0; ; $start += $pageSize) {
            $page = $this->search->query($integration, $property, $chunk['from'], $chunk['to'], self::SEARCH_DIMENSIONS, $pageSize, $start);
            $rows += $this->store('search_metrics', MetricNormalizer::searchRows($integration->project_id, $page, self::SEARCH_DIMENSIONS), ['project_id', 'date', 'query_hash', 'page_hash', 'country', 'device', 'search_appearance'], ['query', 'page_url', 'clicks', 'impressions', 'ctr', 'position', 'updated_at']);
            if (count($page) < $pageSize) {
                break;
            }
        }

        // Search appearance: a separate run per day (the dimension cannot be combined with the others). Best effort:
        // a failure other than auth/quota only costs this optional table, it must not fail the whole chunk.
        for ($day = CarbonImmutable::parse($chunk['from']); $day->lte(CarbonImmutable::parse($chunk['to'])); $day = $day->addDay()) {
            try {
                $page = $this->search->query($integration, $property, $day->toDateString(), $day->toDateString(), ['searchAppearance'], $pageSize, 0);
                $rows += $this->store('search_metrics', MetricNormalizer::searchRows($integration->project_id, $page, ['searchAppearance'], $day->toDateString()), ['project_id', 'date', 'query_hash', 'page_hash', 'country', 'device', 'search_appearance'], ['clicks', 'impressions', 'ctr', 'position', 'updated_at']);
            } catch (TokenRevokedException|QuotaExceededException $e) {
                throw $e;
            } catch (GoogleApiException $e) {
                Log::notice('Search appearance report skipped', ['integration_id' => $integration->id, 'date' => $day->toDateString(), 'reason' => $e->getMessage()]);
            }
        }

        return $rows;
    }

    /** @param array{from: string, to: string} $chunk */
    private function syncAnalyticsChunk(Integration $integration, array $chunk): int
    {
        $property = (string) $integration->gaProperty()['id'];
        $rows = 0;
        $limit = 10000;

        foreach (self::GA_REPORTS as $kind => [$dimensions, $organic]) {
            for ($offset = 0; ; $offset += $limit) {
                $result = $this->analytics->runReport($integration, $property, $chunk['from'], $chunk['to'], $dimensions, self::GA_METRICS, $organic, $limit, $offset);
                $rows += $this->store('analytics_metrics', MetricNormalizer::analyticsRows($integration->project_id, $kind, $result['rows']), ['project_id', 'date', 'kind', 'dimension_hash'], ['dimension', 'sessions', 'users', 'engaged_sessions', 'engagement_rate', 'conversions', 'updated_at']);
                if (count($result['rows']) < $limit) {
                    break;
                }
            }
        }

        return $rows;
    }

    /**
     * Upsert in batches of seo.sync.batch_size.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $unique
     * @param  list<string>  $update
     */
    private function store(string $table, array $rows, array $unique, array $update): int
    {
        if ($rows === []) {
            return 0;
        }
        $stamp = Clock::now()->toDateTimeString();
        foreach (array_chunk($rows, max(1, (int) config('seo.sync.batch_size'))) as $batch) {
            DB::table($table)->upsert(array_map(fn ($r) => $r + ['created_at' => $stamp, 'updated_at' => $stamp], $batch), $unique, $update);
        }

        return count($rows);
    }

    private function later(mixed $current, string $candidate): string
    {
        $current = $current?->toDateString();

        return $current !== null && $current > $candidate ? $current : $candidate;
    }
}
