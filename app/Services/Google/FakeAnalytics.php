<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Contracts\GoogleAnalytics;
use App\Models\Integration;

/**
 * In-memory Analytics for tests. Logical rows: date (Y-m-d), landingPage, sessionDefaultChannelGroup, sessionSourceMedium
 * (any may be missing) and the metrics. runReport() groups by the requested dimensions like GA4 does.
 */
class FakeAnalytics implements GoogleAnalytics
{
    /** @var list<array{id: string, name: string, account: string}> */
    public array $properties = [];

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var list<array<string, mixed>> */
    public array $calls = [];

    /** @var list<\Throwable> */
    public array $failures = [];

    public function reset(): void
    {
        $this->properties = $this->rows = $this->calls = $this->failures = [];
    }

    public function listProperties(Integration $integration): array
    {
        $this->maybeFail();

        return $this->properties;
    }

    public function runReport(Integration $integration, string $property, string $startDate, string $endDate, array $dimensions, array $metrics, bool $organicOnly = true, int $limit = 10000, int $offset = 0): array
    {
        $this->calls[] = compact('property', 'startDate', 'endDate', 'dimensions', 'organicOnly');
        $this->maybeFail();

        $grouped = [];
        foreach ($this->rows as $row) {
            if ($row['date'] < $startDate || $row['date'] > $endDate) {
                continue;
            }
            if ($organicOnly && ($row['sessionDefaultChannelGroup'] ?? 'Organic Search') !== 'Organic Search') {
                continue;
            }
            $keys = array_map(fn ($d) => $d === 'date' ? str_replace('-', '', $row['date']) : (string) ($row[$d] ?? '(not set)'), $dimensions);
            $id = implode("\x1f", $keys);
            $g = $grouped[$id] ?? ['dimensions' => $keys, 'm' => array_fill_keys($metrics, 0.0)];
            foreach ($metrics as $m) {
                $g['m'][$m] += (float) ($row[$m] ?? 0);
            }
            $grouped[$id] = $g;
        }
        ksort($grouped);
        $rows = array_map(fn ($g) => ['dimensions' => $g['dimensions'], 'metrics' => array_map(fn ($m) => $g['m'][$m], $metrics)], array_values($grouped));

        return ['rows' => array_slice($rows, $offset, $limit), 'row_count' => count($rows)];
    }

    private function maybeFail(): void
    {
        if ($this->failures !== []) {
            throw array_shift($this->failures);
        }
    }
}
