<?php

declare(strict_types=1);

namespace App\Services\Keywords\Providers;

use App\Contracts\KeywordDataProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Ahrefs API v3 (JSON, bearer token). Uses the project's own API key.
 * NOTE: written from the public API documentation and covered by Http::fake() tests only; it has not been run against the live service.
 */
final class AhrefsProvider implements KeywordDataProvider
{
    private const BASE = 'https://api.ahrefs.com/v3/';

    public function __construct(private string $apiKey) {}

    public function name(): string
    {
        return 'ahrefs';
    }

    public function metrics(array $keywords, string $country): array
    {
        if ($keywords === []) {
            return [];
        }
        $json = $this->call('keywords-explorer/overview', ['country' => $country, 'select' => 'keyword,volume,difficulty', 'keywords' => implode(',', $keywords)]);
        $out = [];
        foreach ((array) ($json['keywords'] ?? []) as $r) {
            if (is_array($r) && isset($r['keyword'])) {
                $out[mb_strtolower((string) $r['keyword'])] = ['volume' => self::int($r['volume'] ?? null), 'difficulty' => self::difficulty($r['difficulty'] ?? null)];
            }
        }

        return $out;
    }

    public function related(string $keyword, string $country, int $limit = 10): array
    {
        $json = $this->call('keywords-explorer/related-terms', ['country' => $country, 'select' => 'keyword,volume,difficulty', 'keywords' => $keyword, 'limit' => max(1, min(50, $limit))]);

        return array_values(array_map(fn ($r) => ['keyword' => (string) $r['keyword'], 'volume' => self::int($r['volume'] ?? null), 'difficulty' => self::difficulty($r['difficulty'] ?? null)],
            array_filter((array) ($json['keywords'] ?? []), fn ($r) => is_array($r) && ! empty($r['keyword']))));
    }

    public function rankingKeywords(string $domain, string $country, int $limit = 100): array
    {
        $json = $this->call('site-explorer/organic-keywords', ['target' => $domain, 'country' => $country, 'date' => now('UTC')->subDays(2)->toDateString(), 'select' => 'keyword,best_position,volume,best_position_url', 'limit' => max(1, min(1000, $limit))]);

        return array_values(array_map(fn ($r) => ['keyword' => (string) $r['keyword'], 'position' => isset($r['best_position']) && is_numeric($r['best_position']) ? (float) $r['best_position'] : null, 'volume' => self::int($r['volume'] ?? null), 'url' => $r['best_position_url'] ?? null],
            array_filter((array) ($json['keywords'] ?? []), fn ($r) => is_array($r) && ! empty($r['keyword']))));
    }

    public function competitors(string $domain, string $country, int $limit = 10): array
    {
        $json = $this->call('site-explorer/organic-competitors', ['target' => $domain, 'country' => $country, 'date' => now('UTC')->subDays(2)->toDateString(), 'select' => 'competitor_domain,keywords_common,keywords_target', 'limit' => max(1, min(50, $limit))]);

        $out = [];
        foreach ((array) ($json['competitors'] ?? []) as $r) {
            if (! is_array($r) || empty($r['competitor_domain'])) {
                continue;
            }
            $common = self::int($r['keywords_common'] ?? null);
            $own = self::int($r['keywords_target'] ?? null);
            $out[] = ['domain' => mb_strtolower((string) $r['competitor_domain']), 'shared_keywords' => $common, 'overlap' => $common !== null && $own !== null && $own > 0 ? max(0, min(100, (int) round($common / $own * 100))) : null];
        }

        return $out;
    }

    /** @param array<string, scalar> $query @return array<string, mixed> */
    private function call(string $path, array $query): array
    {
        try {
            $response = Http::withToken($this->apiKey)->acceptJson()->timeout(20)->retry(1, 500, throw: false)->get(self::BASE.$path, $query);
        } catch (ConnectionException) {
            throw new KeywordProviderException(__('Ahrefs could not be reached. Try again later.'), 'unavailable');
        }
        $this->check($response);
        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function check(Response $r): void
    {
        match (true) {
            $r->status() === 401 || $r->status() === 403 => throw new KeywordProviderException(__('Ahrefs rejected the API key.'), 'auth'),
            $r->status() === 402 || $r->status() === 429 => throw new KeywordProviderException(__('The Ahrefs API limit is reached. Try again later.'), 'quota'),
            $r->status() === 422 || $r->status() === 400 => throw new KeywordProviderException(__('Ahrefs did not accept this request.'), 'invalid'),
            $r->failed() => throw new KeywordProviderException(__('Ahrefs is not available right now.'), 'unavailable'),
            default => null,
        };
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
