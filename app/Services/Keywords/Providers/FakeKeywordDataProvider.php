<?php

declare(strict_types=1);

namespace App\Services\Keywords\Providers;

use App\Contracts\KeywordDataProvider;

/** In-memory provider for tests (no network). Figures are set by the test; `fail` simulates a provider problem of the given kind. */
final class FakeKeywordDataProvider implements KeywordDataProvider
{
    /** @var array<string, array{volume: int|null, difficulty: int|null}> */
    public array $metrics = [];

    /** @var list<array{keyword: string, volume: int|null, difficulty: int|null}> */
    public array $related = [];

    /** @var list<array{keyword: string, position: float|null, volume: int|null, url: string|null}> */
    public array $ranking = [];

    /** @var list<array{domain: string, shared_keywords: int|null, overlap: int|null}> */
    public array $competitors = [];

    /** @var array<string, list<array{keyword: string, position: float|null, volume: int|null, url: string|null}>> ranking keywords per domain (falls back to) */
    public array $rankingByDomain = [];

    public ?string $fail = null;

    /** @var list<list<string>> */
    public array $calls = [];

    public function name(): string
    {
        return 'fake';
    }

    public function metrics(array $keywords, string $country): array
    {
        $this->calls[] = $keywords;
        $this->maybeFail();

        return array_intersect_key($this->metrics, array_flip($keywords));
    }

    public function related(string $keyword, string $country, int $limit = 10): array
    {
        $this->maybeFail();

        return array_slice($this->related, 0, $limit);
    }

    public function rankingKeywords(string $domain, string $country, int $limit = 100): array
    {
        $this->maybeFail();

        return array_slice($this->rankingByDomain[$domain] ?? $this->ranking, 0, $limit);
    }

    public function competitors(string $domain, string $country, int $limit = 10): array
    {
        $this->maybeFail();

        return array_slice($this->competitors, 0, $limit);
    }

    private function maybeFail(): void
    {
        if ($this->fail !== null) {
            throw new KeywordProviderException('The fake provider failed ('.$this->fail.').', $this->fail);
        }
    }
}
