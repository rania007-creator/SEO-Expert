<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Contracts\GoogleAnalytics;
use App\Models\Integration;

/** Real Google Analytics 4 client (Admin API v1beta + Data API v1beta). */
class HttpAnalyticsClient implements GoogleAnalytics
{
    private const ADMIN = 'https://analyticsadmin.googleapis.com/v1beta';

    private const DATA = 'https://analyticsdata.googleapis.com/v1beta';

    public function __construct(private GoogleHttp $http) {}

    public function listProperties(Integration $integration): array
    {
        $out = [];
        $pageToken = null;
        for ($i = 0; $i < 10; $i++) {   // bounded paging
            $data = $this->http->request($integration, 'GET', self::ADMIN.'/accountSummaries', null, array_filter(['pageSize' => 200, 'pageToken' => $pageToken]));
            foreach ((array) ($data['accountSummaries'] ?? []) as $account) {
                if (! is_array($account)) {
                    continue;
                }
                foreach ((array) ($account['propertySummaries'] ?? []) as $property) {
                    if (is_array($property) && is_string($property['property'] ?? null) && preg_match('#^properties/\d+$#', $property['property'])) {
                        $out[] = ['id' => $property['property'], 'name' => (string) ($property['displayName'] ?? $property['property']), 'account' => (string) ($account['displayName'] ?? '')];
                    }
                }
            }
            $pageToken = $data['nextPageToken'] ?? null;
            if (! is_string($pageToken) || $pageToken === '') {
                break;
            }
        }

        return $out;
    }

    public function runReport(Integration $integration, string $property, string $startDate, string $endDate, array $dimensions, array $metrics, bool $organicOnly = true, int $limit = 10000, int $offset = 0): array
    {
        if (! preg_match('#^properties/\d+$#', $property)) {
            throw new GoogleApiException('The Analytics property identifier is not valid.', 400);
        }

        $body = [
            'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
            'dimensions' => array_map(fn ($n) => ['name' => $n], $dimensions),
            'metrics' => array_map(fn ($n) => ['name' => $n], $metrics),
            'limit' => $limit,
            'offset' => $offset,
            'keepEmptyRows' => false,
        ];
        if ($organicOnly) {
            $body['dimensionFilter'] = ['filter' => ['fieldName' => 'sessionDefaultChannelGroup', 'stringFilter' => ['matchType' => 'EXACT', 'value' => 'Organic Search']]];
        }

        $data = $this->http->request($integration, 'POST', self::DATA.'/'.$property.':runReport', $body);

        $rows = [];
        foreach ((array) ($data['rows'] ?? []) as $row) {
            $dims = is_array($row) ? ($row['dimensionValues'] ?? null) : null;
            $mets = is_array($row) ? ($row['metricValues'] ?? null) : null;
            if (! is_array($dims) || ! is_array($mets) || count($dims) !== count($dimensions) || count($mets) !== count($metrics)) {
                continue;   // malformed row: skipped
            }
            $rows[] = [
                'dimensions' => array_map(fn ($d) => (string) ($d['value'] ?? ''), $dims),
                'metrics' => array_map(fn ($m) => (float) ($m['value'] ?? 0), $mets),
            ];
        }

        return ['rows' => $rows, 'row_count' => (int) ($data['rowCount'] ?? count($rows))];
    }
}
