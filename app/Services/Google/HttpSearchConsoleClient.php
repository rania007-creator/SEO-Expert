<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Contracts\GoogleSearchConsole;
use App\Models\Integration;

/** Real Search Console client (webmasters v3). Tested with Http::fake() and the recorded JSON in tests/Fixtures/google. */
class HttpSearchConsoleClient implements GoogleSearchConsole
{
    private const BASE = 'https://www.googleapis.com/webmasters/v3';

    public function __construct(private GoogleHttp $http) {}

    public function listSites(Integration $integration): array
    {
        $data = $this->http->request($integration, 'GET', self::BASE.'/sites');
        $sites = [];
        foreach ((array) ($data['siteEntry'] ?? []) as $entry) {
            if (! is_array($entry) || ! is_string($entry['siteUrl'] ?? null) || $entry['siteUrl'] === '') {
                continue;   // malformed entry: skipped
            }
            $sites[] = [
                'id' => $entry['siteUrl'],
                'type' => str_starts_with($entry['siteUrl'], 'sc-domain:') ? 'Domain' : 'URL prefix',
                'level' => (string) ($entry['permissionLevel'] ?? 'siteUnverifiedUser'),
            ];
        }

        return $sites;
    }

    public function query(Integration $integration, string $property, string $startDate, string $endDate, array $dimensions, int $rowLimit = 25000, int $startRow = 0, array $filters = []): array
    {
        $body = [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dimensions' => $dimensions,
            'rowLimit' => $rowLimit,
            'startRow' => $startRow,
            'type' => 'web',
            'dataState' => 'final',
        ];
        if ($filters !== []) {
            $body['dimensionFilterGroups'] = [['groupType' => 'and', 'filters' => array_map(fn ($f) => ['dimension' => $f['dimension'], 'operator' => $f['operator'] ?? 'equals', 'expression' => $f['expression']], $filters)]];
        }

        $data = $this->http->request($integration, 'POST', self::BASE.'/sites/'.rawurlencode($property).'/searchAnalytics/query', $body);

        $rows = [];
        foreach ((array) ($data['rows'] ?? []) as $row) {
            // Malformed rows are skipped, never fatal.
            if (! is_array($row) || ! is_array($row['keys'] ?? null) || count($row['keys']) !== count($dimensions)) {
                continue;
            }
            $rows[] = [
                'keys' => array_map('strval', array_values($row['keys'])),
                'clicks' => (float) ($row['clicks'] ?? 0),
                'impressions' => (float) ($row['impressions'] ?? 0),
                'ctr' => (float) ($row['ctr'] ?? 0),
                'position' => (float) ($row['position'] ?? 0),
            ];
        }

        return $rows;
    }
}
