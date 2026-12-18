<?php

declare(strict_types=1);

namespace App\Services\Competitors;

/**
 * Groups gaps into topic clusters (guide M7.6): the term shared by the most gaps becomes a cluster, its gaps are assigned to it,
 * and the next term is chosen from the gaps that are left. A cluster needs at least two gaps. Deterministic (ties break alphabetically).
 * Each cluster gets a suggested pillar page title.
 */
final class ClusterBuilder
{
    private const MAX_CLUSTERS = 8;

    /**
     * @param  array<string, list<string>>  $items  item key => its (stemmed) topic terms
     * @return array{clusters: list<array{key: string, name: string, pillar: string, terms: list<string>}>, assignment: array<string, string>}
     */
    public function build(array $items): array
    {
        $sets = array_map(fn (array $t) => array_flip(array_unique($t)), $items);
        $clusters = [];
        $assignment = $this->assign($sets, $clusters);

        return ['clusters' => $clusters, 'assignment' => $assignment];
    }

    /**
     * @param  array<string, array<string, int>>  $sets
     * @param  list<array{key: string, name: string, pillar: string, terms: list<string>}>  $clusters  filled
     * @return array<string, string> item key => cluster key
     */
    private function assign(array $sets, array &$clusters): array
    {
        $assignment = [];
        while (count($clusters) < self::MAX_CLUSTERS) {
            $term = $this->nextTerm($sets, $assignment);
            if ($term === null) {
                break;
            }
            $co = [];
            foreach ($sets as $key => $terms) {
                if (isset($assignment[$key]) || ! isset($terms[$term])) {
                    continue;
                }
                $assignment[$key] = $this->key($term);
                foreach (array_keys($terms) as $t) {
                    if ($t !== $term) {
                        $co[$t] = ($co[$t] ?? 0) + 1;
                    }
                }
            }
            uksort($co, fn ($a, $b) => [$co[$b], $a] <=> [$co[$a], $b]);
            $clusters[] = [
                'key' => $this->key($term),
                'name' => mb_convert_case($term, MB_CASE_TITLE),
                'pillar' => (string) __('The complete guide to :topic', ['topic' => $term]),
                'terms' => array_slice(array_merge([$term], array_map('strval', array_keys($co))), 0, 5),
            ];
        }

        return $assignment;
    }

    /**
     * The term shared by the most unassigned items (at least two); a term in nearly every item says nothing and is skipped.
     *
     * @param  array<string, array<string, int>>  $sets
     * @param  array<string, string>  $assignment
     */
    private function nextTerm(array $sets, array $assignment): ?string
    {
        $df = [];
        foreach ($sets as $key => $terms) {
            if (isset($assignment[$key])) {
                continue;
            }
            foreach (array_keys($terms) as $term) {
                $df[$term] = ($df[$term] ?? 0) + 1;
            }
        }
        $total = count($sets);
        $df = array_filter($df, fn (int $n) => $n >= 2 && ($total < 6 || $n <= (int) ceil($total * 0.7)));
        if ($df === []) {
            return null;
        }
        uksort($df, fn ($a, $b) => [$df[$b], $a] <=> [$df[$a], $b]);

        return (string) array_key_first($df);
    }

    private function key(string $term): string
    {
        return mb_substr(trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($term)), '-'), 0, 60) ?: 'topic';
    }
}
