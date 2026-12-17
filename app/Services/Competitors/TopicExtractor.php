<?php

declare(strict_types=1);

namespace App\Services\Competitors;

/**
 * Topic terms of a page (guide M7.4): normalised unigrams and bigrams taken from the title, headings, description and the short
 * text summary. Terms are weighted by where they appear (title and H1 count most). `terms()` returns the weighted term frequency of one page;
 * `tfidf()` turns a set of such pages into TF-IDF vectors (L2 normalised) so pages of different sites can be compared with `cosine()`.
 * Pure and deterministic: no network, no database. All input is untrusted page text and only ever used as plain strings.
 */
final class TopicExtractor
{
    private const W_TITLE = 3.0;

    private const W_H1 = 3.0;

    private const W_H2 = 2.0;

    private const W_OTHER = 1.0;

    /**
     * @param  list<array{level: int, text: string}>  $headings
     * @return array<string, float> term => weighted frequency, the strongest $limit terms
     */
    public function terms(?string $title, array $headings, ?string $description, ?string $summary, ?string $lang = null, ?int $limit = null): array
    {
        $limit ??= (int) config('seo.competitors.topics_per_page');
        $stop = StopWords::forLanguage($lang);
        $weights = [];
        $add = function (?string $text, float $weight) use (&$weights, $stop): void {
            foreach ($this->phrases((string) $text, $stop) as $term) {
                $weights[$term] = ($weights[$term] ?? 0.0) + $weight * (str_contains($term, ' ') ? 1.5 : 1.0);
            }
        };

        $add($title, self::W_TITLE);
        foreach ($headings as $h) {
            $add($h['text'], $h['level'] === 1 ? self::W_H1 : ($h['level'] <= 3 ? self::W_H2 : self::W_OTHER));
        }
        $add($description, self::W_OTHER);
        $add($summary, self::W_OTHER);

        arsort($weights);

        return array_map(fn (float $w) => round($w, 3), array_slice($weights, 0, max(1, $limit), true));
    }

    /**
     * @param  array<string|int, array<string, float>>  $docs  term-frequency maps keyed by anything
     * @return array<string|int, array<string, float>> TF-IDF vectors with the same keys
     */
    public function tfidf(array $docs): array
    {
        $n = count($docs);
        $df = [];
        foreach ($docs as $tf) {
            foreach (array_keys($tf) as $term) {
                $df[$term] = ($df[$term] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($docs as $key => $tf) {
            $vec = [];
            $norm = 0.0;
            foreach ($tf as $term => $w) {
                $v = (1 + log(1 + $w)) * (log(($n + 1) / (($df[$term] ?? 0) + 1)) + 1);
                $vec[$term] = $v;
                $norm += $v * $v;
            }
            $norm = sqrt($norm);
            $out[$key] = $norm > 0 ? array_map(fn (float $v) => $v / $norm, $vec) : [];
        }

        return $out;
    }

    /**
     * @param  array<string, float>  $a
     * @param  array<string, float>  $b
     */
    public static function cosine(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        if (count($a) > count($b)) {
            [$a, $b] = [$b, $a];
        }
        $dot = 0.0;
        foreach ($a as $term => $w) {
            if (isset($b[$term])) {
                $dot += $w * $b[$term];
            }
        }
        $na = sqrt(array_sum(array_map(fn ($w) => $w * $w, $a)));
        $nb = sqrt(array_sum(array_map(fn ($w) => $w * $w, $b)));

        return $na > 0 && $nb > 0 ? min(1.0, $dot / ($na * $nb)) : 0.0;
    }

    /** Sums vectors (a group of pages becomes one topic vector). @param list<array<string, float>> $vectors @return array<string, float> */
    public static function sum(array $vectors): array
    {
        $out = [];
        foreach ($vectors as $v) {
            foreach ($v as $term => $w) {
                $out[$term] = ($out[$term] ?? 0.0) + $w;
            }
        }

        return $out;
    }

    /** Lower-cased words of a text without stop-words: the comparison base of "is this subtopic covered?". @return list<string> */
    public function words(string $text, ?string $lang = null): array
    {
        $stop = StopWords::forLanguage($lang);
        $out = [];
        foreach ($this->tokens($text) as $t) {
            if (! isset($stop[$t]) && $this->usable($t)) {
                $out[] = $this->stem($t);
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Unigrams plus bigrams of consecutive meaningful words; a stop-word or punctuation ends the run, so "shoes for wide feet" gives
     * "shoe", "wide", "feet" and "wide feet".
     *
     * @param  array<string, true>  $stop
     * @return list<string>
     */
    private function phrases(string $text, array $stop): array
    {
        $out = [];
        foreach (preg_split('/\s[-|\/–—]\s|[^\p{L}\p{N}\s\'’\-]+/u', mb_strtolower($text)) ?: [] as $segment) {
            $prev = null;
            foreach ($this->tokens($segment) as $token) {
                if (isset($stop[$token]) || ! $this->usable($token)) {
                    $prev = null;

                    continue;
                }
                $word = $this->stem($token);
                $out[] = $word;
                if ($prev !== null) {
                    $out[] = $prev.' '.$word;
                }
                $prev = $word;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function tokens(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\x{2019}\'\-]*/u', mb_strtolower($text), $m);

        return array_map(fn (string $t) => trim($t, "-'’"), $m[0]);
    }

    private function usable(string $token): bool
    {
        return mb_strlen($token) >= 3 && ! ctype_digit($token) && mb_strlen($token) <= 40;
    }

    /** A very small plural normaliser: "shoes" and "shoe", "plans" and "plan" are one term. */
    private function stem(string $word): string
    {
        $len = mb_strlen($word);
        if ($len > 4 && str_ends_with($word, 'ies')) {
            return mb_substr($word, 0, -3).'y';
        }
        if ($len > 3 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss') && ! str_ends_with($word, 'us') && ! str_ends_with($word, 'is')) {
            return mb_substr($word, 0, -1);
        }

        return $word;
    }
}
