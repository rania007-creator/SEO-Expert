<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Integration;

/** Google Search Console API (read-only). The real client talks to Google; tests bind the in-memory fake. */
interface GoogleSearchConsole
{
    /**
     * Properties the connected account can see (sites.list).
     *
     * @return list<array{id: string, type: string, level: string}>
     */
    public function listSites(Integration $integration): array;

    /**
     * One page of searchAnalytics.query rows.
     *
     * @param  list<string>  $dimensions  any of date, query, page, country, device, searchAppearance
     * @param  list<array{dimension: string, operator?: string, expression: string}>  $filters
     * @return list<array{keys: list<string>, clicks: int|float, impressions: int|float, ctr: float, position: float}>
     */
    public function query(Integration $integration, string $property, string $startDate, string $endDate, array $dimensions, int $rowLimit = 25000, int $startRow = 0, array $filters = []): array;
}
