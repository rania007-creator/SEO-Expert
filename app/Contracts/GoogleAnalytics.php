<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Integration;

/** Google Analytics 4 Admin + Data APIs (read-only). The real client talks to Google; tests bind the in-memory fake. */
interface GoogleAnalytics
{
    /**
     * GA4 properties of the connected account (Admin API account summaries).
     *
     * @return list<array{id: string, name: string, account: string}>
     */
    public function listProperties(Integration $integration): array;

    /**
     * One page of a runReport result.
     *
     * @param  list<string>  $dimensions  GA4 dimension names (date, landingPage, sessionDefaultChannelGroup, sessionSourceMedium)
     * @param  list<string>  $metrics  GA4 metric names (sessions, totalUsers, engagedSessions, engagementRate, keyEvents)
     * @return array{rows: list<array{dimensions: list<string>, metrics: list<float>}>, row_count: int}
     */
    public function runReport(Integration $integration, string $property, string $startDate, string $endDate, array $dimensions, array $metrics, bool $organicOnly = true, int $limit = 10000, int $offset = 0): array;
}
