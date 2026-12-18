<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Services\Crawler\UrlNormalizer;
use Carbon\CarbonImmutable;

/**
 * Turns raw Google rows into the rows stored in search_metrics / analytics_metrics (guide M5.6).
 * Pure functions: no database, no network. Rows that collapse to the same key (for example "Shoes" and "shoes ")
 * are merged, never dropped, so an upsert batch never contains two rows with one key.
 */
final class MetricNormalizer
{
    public const MAX_QUERY_LENGTH = 1000;

    public const MAX_URL_LENGTH = 2048;

    /** lowercase, trimmed, whitespace collapsed (Unicode safe). */
    public static function query(string $query): string
    {
        $q = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', mb_scrub($query, 'UTF-8'))), 'UTF-8');

        return mb_substr($q, 0, self::MAX_QUERY_LENGTH);
    }

    /** The crawler's canonical URL form when the value is a crawlable URL, otherwise the trimmed value. */
    public static function pageUrl(string $url): string
    {
        $url = trim(mb_scrub($url, 'UTF-8'));

        return mb_substr(UrlNormalizer::normalize($url) ?? $url, 0, self::MAX_URL_LENGTH);
    }

    /** Search Console sends ISO-3 in lower case ("usa"): upper case, ZZZ when unknown. */
    public static function country(string $country): string
    {
        $c = strtoupper(trim($country));

        return preg_match('/^[A-Z]{3}$/', $c) ? $c : 'ZZZ';
    }

    public static function device(string $device): string
    {
        $d = strtolower(trim($device));

        return in_array($d, ['desktop', 'mobile', 'tablet'], true) ? $d : 'other';
    }

    public static function hash(string $normalized): string
    {
        return sha1($normalized);
    }

    /** Valid Y-m-d (or Analytics' YYYYMMDD) as Y-m-d, otherwise null. */
    public static function date(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^\d{8}$/', $value)) {
            $value = substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2);
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $d = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $d !== null && $d->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * @param  list<array{keys: list<string>, clicks: int|float, impressions: int|float, ctr?: float, position: float}>  $rows
     * @param  list<string>  $dimensions  order of the keys in each row
     * @param  string|null  $fixedDate  for runs without a date dimension (the appearance run: one request per day)
     * @return list<array<string, mixed>> rows ready for the upsert (without timestamps)
     */
    public static function searchRows(int $projectId, array $rows, array $dimensions, ?string $fixedDate = null): array
    {
        $out = [];
        foreach ($rows as $row) {
            $k = array_combine($dimensions, array_pad(array_slice($row['keys'], 0, count($dimensions)), count($dimensions), ''));
            $date = self::date((string) ($k['date'] ?? $fixedDate ?? ''));
            $appearance = isset($k['searchAppearance']) ? mb_substr(trim((string) $k['searchAppearance']), 0, 64) : '';
            if ($date === null) {
                continue;
            }
            if (in_array('searchAppearance', $dimensions, true)) {
                if ($appearance === '') {
                    continue;
                }
                $query = '';
                $page = '';
            } else {
                $query = self::query((string) ($k['query'] ?? ''));
                $page = self::pageUrl((string) ($k['page'] ?? ''));
                if ($query === '' || $page === '') {
                    continue;
                }
            }
            $country = self::country((string) ($k['country'] ?? ''));
            $device = self::device((string) ($k['device'] ?? ''));
            $clicks = max(0, (int) round((float) $row['clicks']));
            $impr = max(0, (int) round((float) $row['impressions']));
            $position = max(0.0, (float) $row['position']);

            $key = implode("\x1f", [$date, $query, $page, $country, $device, $appearance]);
            if (isset($out[$key])) {
                // Same key after normalisation: add the counts, average the position weighted by impressions.
                $o = &$out[$key];
                $total = $o['impressions'] + $impr;
                $o['position'] = $total > 0 ? ($o['position'] * $o['impressions'] + $position * $impr) / $total : ($o['position'] + $position) / 2;
                $o['clicks'] += $clicks;
                $o['impressions'] = $total;
                $o['ctr'] = $total > 0 ? $o['clicks'] / $total : 0.0;
                unset($o);

                continue;
            }
            $out[$key] = [
                'project_id' => $projectId, 'date' => $date, 'query' => $query, 'query_hash' => self::hash($query),
                'page_url' => $page, 'page_hash' => self::hash($page), 'country' => $country, 'device' => $device,
                'search_appearance' => $appearance, 'clicks' => $clicks, 'impressions' => $impr,
                // CTR is always recomputed: the value Google sends is not trusted to match the counts.
                'ctr' => $impr > 0 ? $clicks / $impr : 0.0, 'position' => round($position, 4),
            ];
        }

        return array_values($out);
    }

    /**
     * @param  list<array{dimensions: list<string>, metrics: list<float>}>  $rows  metrics order: sessions, totalUsers, engagedSessions, engagementRate, keyEvents
     * @return list<array<string, mixed>>
     */
    public static function analyticsRows(int $projectId, string $kind, array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $date = self::date((string) ($row['dimensions'][0] ?? ''));
            if ($date === null) {
                continue;
            }
            $dimension = $kind === 'total' ? '' : mb_substr(trim(mb_scrub((string) ($row['dimensions'][1] ?? ''), 'UTF-8')), 0, 500);
            if ($kind !== 'total' && $dimension === '') {
                continue;
            }
            [$sessions, $users, $engaged, , $conversions] = array_pad($row['metrics'], 5, 0.0);
            $sessions = max(0, (int) round($sessions));
            $engaged = max(0, (int) round($engaged));

            $key = $date."\x1f".$kind."\x1f".$dimension;
            $prev = $out[$key] ?? null;
            if ($prev) {
                $sessions += $prev['sessions'];
                $engaged += $prev['engaged_sessions'];
                $users = $prev['users'] + $users;
                $conversions = $prev['conversions'] + $conversions;
            }
            $out[$key] = [
                'project_id' => $projectId, 'date' => $date, 'kind' => $kind, 'dimension' => $dimension, 'dimension_hash' => sha1($dimension),
                'sessions' => $sessions, 'users' => max(0, (int) round($users)), 'engaged_sessions' => $engaged,
                'engagement_rate' => $sessions > 0 ? min(1.0, $engaged / $sessions) : 0.0, 'conversions' => max(0, (int) round($conversions)),
            ];
        }

        return array_values($out);
    }
}
