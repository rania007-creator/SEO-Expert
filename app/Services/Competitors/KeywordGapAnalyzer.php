<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Contracts\KeywordDataProvider;
use App\Models\Competitor;
use App\Models\CompetitorKeyword;
use App\Models\Keyword;
use App\Models\Project;
use App\Services\Content\IntentClassifier;
use App\Services\Keywords\Providers\KeywordProviderException;

/**
 * Keyword gaps (guide M7.5): keywords a competitor ranks for (provider data only) where the project has no meaningful ranking: no Search Console
 * impressions in the current window, or a position worse than `our_min_position`. Volume comes from the provider's ranking list and difficulty from
 * a provider metrics call for the best candidates; both stay null when the provider does not know them. Nothing is estimated.
 */
final class KeywordGapAnalyzer
{
    public function __construct(private IntentClassifier $intents) {}

    /**
     * @param  iterable<Competitor>  $competitors  the active competitors
     * @return list<array{keyword: string, normalized: string, intent: string|null, volume: int|null, difficulty: int|null, our_position: float|null, competitors: list<array{id: int, position: float|null}>, score: int}>
     */
    public function analyze(Project $project, iterable $competitors, ?KeywordDataProvider $provider = null, string $country = 'us'): array
    {
        $ids = [];
        foreach ($competitors as $c) {
            $ids[] = $c->id;
        }
        if ($ids === []) {
            return [];
        }

        $maxPos = (float) config('seo.competitors.max_competitor_position');
        $ours = Keyword::query()->where('project_id', $project->id)->get(['normalized', 'current_position', 'current_impressions'])->keyBy('normalized');

        $byKeyword = [];
        foreach (CompetitorKeyword::query()->whereIn('competitor_id', $ids)->whereNotNull('position')->where('position', '<=', $maxPos)->orderBy('id')->lazyById(1000) as $r) {
            $entry = $byKeyword[$r->normalized] ?? ['keyword' => $r->keyword, 'volume' => null, 'competitors' => []];
            $entry['volume'] = max((int) $entry['volume'], (int) $r->volume) ?: null;
            $entry['competitors'][$r->competitor_id] = $r->position;
            $byKeyword[$r->normalized] = $entry;
        }

        $minPos = (float) config('seo.competitors.our_min_position');
        $context = IntentClassifier::contextFor($project);
        $activeCount = count($ids);
        $gaps = [];
        foreach ($byKeyword as $normalized => $g) {
            $mine = $ours[$normalized] ?? null;
            if ($mine !== null && $mine->current_impressions > 0 && $mine->current_position !== null && $mine->current_position <= $minPos) {
                continue;   // we already rank meaningfully
            }
            $gap = [
                'keyword' => $g['keyword'], 'normalized' => (string) $normalized, 'intent' => $this->intents->classify($g['keyword'], $context)?->value, 'volume' => $g['volume'], 'difficulty' => null,
                'our_position' => $mine !== null && $mine->current_position !== null && $mine->current_impressions > 0 ? (float) $mine->current_position : null,
                'competitors' => array_map(fn ($id, $pos) => ['id' => (int) $id, 'position' => $pos], array_keys($g['competitors']), array_values($g['competitors'])),
            ];
            $gap['score'] = $this->score($gap, $activeCount);
            $gaps[(string) $normalized] = $gap;
        }

        // Difficulty only for the strongest candidates (one provider call per 100 keywords).
        if ($provider !== null && $gaps !== []) {
            uasort($gaps, fn ($a, $b) => $b['score'] <=> $a['score']);
            $gaps = $this->withDifficulty($gaps, $provider, $country, $activeCount);
        }

        uasort($gaps, fn ($a, $b) => [$b['score'], $a['normalized']] <=> [$a['score'], $b['normalized']]);

        return array_values(array_slice($gaps, 0, (int) config('seo.competitors.max_gaps')));
    }

    /**
     * @param  array<string, array<string, mixed>>  $gaps
     * @return array<string, array<string, mixed>>
     */
    private function withDifficulty(array $gaps, KeywordDataProvider $provider, string $country, int $activeCount): array
    {
        try {
            foreach (array_chunk(array_slice(array_keys($gaps), 0, 200), (int) config('seo.keywords.provider_batch')) as $batch) {
                foreach ($provider->metrics($batch, $country) as $k => $m) {
                    $k = mb_strtolower((string) $k);
                    if (isset($gaps[$k])) {
                        $gaps[$k]['volume'] ??= $m['volume'];
                        $gaps[$k]['difficulty'] = $m['difficulty'];
                        $gaps[$k]['score'] = $this->score($gaps[$k], $activeCount);
                    }
                }
            }
        } catch (KeywordProviderException) {
            // difficulty stays unknown; the gaps themselves are still valid
        }

        return $gaps;
    }

    /** Opportunity-style score: competitor coverage, demand (volume), ease (difficulty) and how strongly the best competitor ranks. Unknown volume or difficulty count as neutral. */
    public function score(array $gap, int $activeCount): int
    {
        $coverage = min(1.0, count($gap['competitors']) / max(2, min($activeCount, 3)));
        $demand = $gap['volume'] === null ? 0.5 : min(1.0, log10(max(1, $gap['volume'])) / 4.5);
        $ease = $gap['difficulty'] === null ? 0.5 : 1 - $gap['difficulty'] / 100;
        $best = min(array_map(fn ($c) => $c['position'] ?? 30.0, $gap['competitors']));
        $rank = max(0.0, min(1.0, (31 - $best) / 30));

        return (int) max(1, min(99, round(100 * (0.35 * $coverage + 0.30 * $demand + 0.20 * $ease + 0.15 * $rank))));
    }
}
