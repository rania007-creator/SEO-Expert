<?php

declare(strict_types=1);

namespace App\Services\Keywords\Providers;

use App\Contracts\KeywordDataProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Semrush Analytics API (https://api.semrush.com, semicolon separated text). Uses the project's own API key.
 * NOTE: written from the public API documentation and covered by Http::fake() tests only; it has not been run against the live service.
 */
final class SemrushProvider implements KeywordDataProvider
{
    private const BASE = 'https://api.semrush.com/';

    public function __construct(private string $apiKey) {}

    public function name(): string
    {
        return 'semrush';
    }

    public function metrics(array $keywords, string $country): array
    {
        if ($keywords === []) {
            return [];
        }
        $rows = $this->call(['type' => 'phrase_these', 'phrase' => implode(';', $keywords), 'database' => $country, 'export_columns' => 'Ph,Nq,Kd']);
        $out = [];
        foreach ($rows as $r) {
            $out[mb_strtolower($r[0] ?? '')] = ['volume' => self::int($r[1] ?? null), 'difficulty' => self::difficulty($r[2] ?? null)];
        }

        return $out;
    }

    public function related(string $keyword, string $country, int $limit = 10): array
    {
        $rows = $this->call(['type' => 'phrase_related', 'phrase' => $keyword, 'database' => $country, 'export_columns' => 'Ph,Nq,Kd', 'display_limit' => max(1, min(50, $limit))]);

        return array_map(fn (array $r) => ['keyword' => (string) ($r[0] ?? ''), 'volume' => self::int($r[1] ?? null), 'difficulty' => self::difficulty($r[2] ?? null)], $rows);
    }

    public function rankingKeywords(string $domain, string $country, int $limit = 100): array
    {
        $rows = $this->call(['type' => 'domain_organic', 'domain' => $domain, 'database' => $country, 'export_columns' => 'Ph,Po,Nq,Ur', 'display_limit' => max(1, min(10000, $limit))]);

        return array_map(fn (array $r) => ['keyword' => (string) ($r[0] ?? ''), 'position' => isset($r[1]) && is_numeric($r[1]) ? (float) $r[1] : null, 'volume' => self::int($r[2] ?? null), 'url' => ($r[3] ?? '') ?: null], $rows);
    }

    public function competitors(string $domain, string $country, int $limit = 10): array
    {
        $rows = $this->call(['type' => 'domain_organic_organic', 'domain' => $domain, 'database' => $country, 'export_columns' => 'Dn,Cr,Np', 'display_limit' => max(1, min(50, $limit))]);

        return array_values(array_map(fn (array $r) => ['domain' => mb_strtolower((string) ($r[0] ?? '')), 'shared_keywords' => self::int($r[2] ?? null), 'overlap' => is_numeric($r[1] ?? null) ? max(0, min(100, (int) round((float) $r[1] * 100))) : null],
            array_filter($rows, fn (array $r) => ($r[0] ?? '') !== '')));
    }

    /** @param array<string, scalar> $query @return list<list<string>> data rows without the header */
    private function call(array $query): array
    {
        try {
            $response = Http::timeout(20)->retry(1, 500, throw: false)->get(self::BASE, $query + ['key' => $this->apiKey]);
        } catch (ConnectionException) {
            throw new KeywordProviderException(__('Semrush could not be reached. Try again later.'), 'unavailable');
        }
        $body = trim($response->body());

        if (preg_match('/^ERROR\s+(\d+)/i', $body, $m)) {
            $code = (int) $m[1];
            if ($code === 50) {
                return [];   // "NOTHING FOUND": the provider simply has no data for these keywords
            }

            throw match (true) {
                in_array($code, [120, 121, 130, 131], true) => new KeywordProviderException(__('Semrush rejected the API key.'), 'auth'),
                in_array($code, [132, 133, 134], true) => new KeywordProviderException(__('The Semrush API units are used up.'), 'quota'),
                $code === 135 => new KeywordProviderException(__('Semrush is limiting requests. Try again later.'), 'quota'),
                default => new KeywordProviderException(__('Semrush returned an error (:code).', ['code' => $code]), 'unavailable'),
            };
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new KeywordProviderException(__('Semrush rejected the API key.'), 'auth');
        }
        if ($response->status() === 429) {
            throw new KeywordProviderException(__('Semrush is limiting requests. Try again later.'), 'quota');
        }
        if ($response->serverError() || $response->failed()) {
            throw new KeywordProviderException(__('Semrush is not available right now.'), 'unavailable');
        }

        $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];
        array_shift($lines);   // header

        return array_values(array_map(fn (string $l) => array_map('trim', explode(';', $l)), array_filter($lines, fn ($l) => trim($l) !== '')));
    }

    private static function int(mixed $v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }

    private static function difficulty(mixed $v): ?int
    {
        return is_numeric($v) ? max(0, min(100, (int) round((float) $v))) : null;
    }
}
