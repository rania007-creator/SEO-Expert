<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Enums\SearchIntent;
use App\Models\Project;

/**
 * Rule-based search intent of a keyword or page title (guide M4.4). Deterministic: the phrase lists and their weights come
 * from config('seo.intent'); the intent with the highest score wins. When nothing matches, or two intents tie, the answer
 * is null ("not clear") instead of a guess. Module 8 may refine unclear cases with AI.
 */
final class IntentClassifier
{
    /**
     * @param  array{business_type?: string|null, brand?: string|null, locations?: list<string>}  $projectContext
     */
    public function classify(string $keywordOrTitle, array $projectContext = []): ?SearchIntent
    {
        $text = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $keywordOrTitle)));
        if ($text === '') {
            return null;
        }

        $scores = [];
        foreach ((array) config('seo.intent.phrases') as $intent => $phrases) {
            $scores[$intent] = 0;
            foreach ((array) $phrases as $phrase => $weight) {
                if ($this->contains($text, (string) $phrase)) {
                    $scores[$intent] += (int) $weight;
                }
            }
        }

        // Navigational: the query names the brand of the website itself.
        $brand = mb_strtolower(trim((string) ($projectContext['brand'] ?? '')));
        if ($brand !== '' && mb_strlen($brand) >= 3 && $this->contains($text, $brand)) {
            $scores['navigational'] += 3;
        }

        // Local: "near me" (in the phrase list) always counts; a place name counts for local businesses.
        if (($projectContext['business_type'] ?? null) === 'local_business') {
            foreach ((array) ($projectContext['locations'] ?? []) as $place) {
                if (mb_strlen(trim($place)) >= 3 && $this->contains($text, mb_strtolower(trim($place)))) {
                    $scores['local'] += 3;
                    break;
                }
            }
        }

        arsort($scores);
        $top = array_key_first($scores);
        $best = $scores[$top];
        if ($best <= 0 || count(array_filter($scores, fn (int $s) => $s === $best)) > 1) {
            return null;
        }

        return SearchIntent::tryFrom((string) $top);
    }

    /** Whole-word / whole-phrase match, so "buy" does not match "buyer" and "vs" does not match "canvas". */
    private function contains(string $text, string $phrase): bool
    {
        return (bool) preg_match('/(?<![\p{L}\p{N}])'.preg_quote($phrase, '/').'(?![\p{L}\p{N}])/u', $text);
    }

    /** The project facts the classifier uses. @return array{business_type: string|null, brand: string, locations: list<string>} */
    public static function contextFor(Project $project): array
    {
        $brand = explode('.', (string) preg_replace('/^www\./', '', $project->domain))[0];

        return [
            'business_type' => $project->business_type->value,
            'brand' => $brand,
            'locations' => array_values(array_filter((array) ($project->settings['locations'] ?? []), 'is_string')),
        ];
    }
}
