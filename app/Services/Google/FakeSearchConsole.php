<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Contracts\GoogleSearchConsole;
use App\Models\Integration;

/**
 * In-memory Search Console for tests (bound in the testing environment): no network. Logical rows carry
 * date/query/page/country/device (and optionally searchAppearance) plus clicks/impressions/position; query() builds
 * the keys of the requested dimensions, filters by date, groups, orders by clicks and slices like the real API.
 */
class FakeSearchConsole implements GoogleSearchConsole
{
    /** @var list<array{id: string, type: string, level: string}> */
    public array $sites = [];

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var list<array<string, mixed>> */
    public array $calls = [];

    /** @var list<\Throwable> thrown one per call, oldest first */
    public array $failures = [];

    /** @var array<int, \Throwable> thrown by the n-th query() call (1-based), to fail a later chunk */
    public array $failAt = [];

    public function reset(): void
    {
        $this->sites = $this->rows = $this->calls = $this->failures = $this->failAt = [];
    }

    public function listSites(Integration $integration): array
    {
        $this->maybeFail();

        return $this->sites;
    }

    public function query(Integration $integration, string $property, string $startDate, string $endDate, array $dimensions, int $rowLimit = 25000, int $startRow = 0, array $filters = []): array
    {
        $this->calls[] = compact('property', 'startDate', 'endDate', 'dimensions', 'rowLimit', 'startRow');
        if (isset($this->failAt[count($this->calls)])) {
            throw $this->failAt[count($this->calls)];
        }
        $this->maybeFail();

        $grouped = [];
        foreach ($this->rows as $row) {
            if ($row['date'] < $startDate || $row['date'] > $endDate) {
                continue;
            }
            // The appearance report only reads rows that carry an appearance; the main report only rows that do not.
            if (in_array('searchAppearance', $dimensions, true) !== isset($row['searchAppearance'])) {
                continue;
            }
            $keys = array_map(fn ($d) => (string) ($row[$d] ?? ''), $dimensions);
            $id = implode("\x1f", $keys);
            $g = $grouped[$id] ?? ['keys' => $keys, 'clicks' => 0, 'impressions' => 0, 'pos' => 0.0];
            $g['clicks'] += $row['clicks'];
            $g['impressions'] += $row['impressions'];
            $g['pos'] += $row['position'] * max(1, $row['impressions']);
            $grouped[$id] = $g;
        }
        $out = [];
        foreach ($grouped as $g) {
            $imp = max(1, $g['impressions']);
            $out[] = ['keys' => $g['keys'], 'clicks' => $g['clicks'], 'impressions' => $g['impressions'], 'ctr' => $g['impressions'] ? $g['clicks'] / $g['impressions'] : 0.0, 'position' => $g['pos'] / $imp];
        }
        usort($out, fn ($a, $b) => [$b['clicks'], $a['keys']] <=> [$a['clicks'], $b['keys']]);

        return array_slice($out, $startRow, $rowLimit);
    }

    private function maybeFail(): void
    {
        if ($this->failures !== []) {
            throw array_shift($this->failures);
        }
    }
}
