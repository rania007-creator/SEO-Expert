<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Support\Csv;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One way to stream a CSV export (guide M12.8), built on the existing App\Support\Csv rules: comma separated, CRLF, UTF-8 BOM for Excel
 * (optional), one line per cell, and cells starting with = + - @ (or a tab/CR) neutralised with a quote (CSV injection).
 * Used by the Module 12 exports (dashboard metrics, alerts, opportunities). The eight older exports of Modules 2–9 already use Csv directly
 * and were deliberately left unchanged (decision 1a: M12.8 is partially implemented).
 */
class ExportService
{
    /**
     * @param  array<string, string>  $columns  header label => cell type (text | number | bool), in column order
     * @param  iterable<array<int, mixed>>  $rows  one list of values per row, in column order
     */
    public function csv(string $filename, array $columns, iterable $rows, bool $bom = true): StreamedResponse
    {
        $types = array_values($columns);

        return response()->streamDownload(function () use ($columns, $rows, $types, $bom) {
            $out = fopen('php://output', 'w');
            if ($bom) {
                Csv::bom($out);
            }
            Csv::row($out, array_map(fn ($h) => Csv::cell($h), array_keys($columns)));
            foreach ($rows as $row) {
                $cells = [];
                foreach (array_values($row) as $i => $value) {
                    $cells[] = Csv::cell($value, $types[$i] ?? 'text');
                }
                Csv::row($out, $cells);
            }
            fclose($out);
        }, self::filename($filename), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** A safe download name: letters, digits, dot, dash; always .csv. */
    public static function filename(string $name): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9.-]+/i', '-', preg_replace('/\.csv$/i', '', $name)), '-.');

        return ($base === '' ? 'export' : mb_substr($base, 0, 150)).'.csv';
    }
}
