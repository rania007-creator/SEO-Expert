<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Keywords\Providers\KeywordProviderException;

/**
 * An optional third-party keyword-data source (Semrush, Ahrefs; Module 6.7). The implementations talk to the network;
 * tests use FakeKeywordDataProvider. Every method throws KeywordProviderException with a user-safe message on failure
 * (wrong key, quota, outage). Nothing is ever estimated: a keyword the provider does not know is simply missing from the result.
 */
interface KeywordDataProvider
{
    /** Provider key: semrush | ahrefs. */
    public function name(): string;

    /**
     * Search volume (searches a month) and difficulty (0–100) of keywords.
     *
     * @param  list<string>  $keywords  normalised keyword texts (at most 100)
     * @param  string  $country  two-letter code, lower case
     * @return array<string, array{volume: int|null, difficulty: int|null}> keyed by the keyword text as sent
     *
     * @throws KeywordProviderException
     */
    public function metrics(array $keywords, string $country): array;

    /**
     * @return list<array{keyword: string, volume: int|null, difficulty: int|null}>
     *
     * @throws KeywordProviderException
     */
    public function related(string $keyword, string $country, int $limit = 10): array;

    /**
     * Keywords a domain ranks for (used by Module 7 gap analysis).
     *
     * @return list<array{keyword: string, position: float|null, volume: int|null, url: string|null}>
     *
     * @throws KeywordProviderException
     */
    public function rankingKeywords(string $domain, string $country, int $limit = 100): array;

    /**
     * Sites that rank for many of the same keywords as the domain (competitor suggestions, Module 7). `overlap` is a percentage.
     *
     * @return list<array{domain: string, shared_keywords: int|null, overlap: int|null}>
     *
     * @throws KeywordProviderException
     */
    public function competitors(string $domain, string $country, int $limit = 10): array;
}
