<?php

declare(strict_types=1);

namespace App\Services\Content;

/**
 * Word based text measurements that work for every script (Latin, Arabic/Urdu, CJK, ...): words are runs of letters and
 * digits (\p{L}\p{N}), all string functions are multibyte.
 */
final class TextMetrics
{
    /** @return list<string> lower-case words */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\x{2019}\'\-]*/u', mb_strtolower($text), $m);

        return $m[0];
    }

    public static function wordCount(string $text): int
    {
        return count(self::words($text));
    }

    /** Whether the text is English: an `en` language tag, or no tag and several very common English words. */
    public static function isEnglish(?string $lang, string $text): bool
    {
        $lang = strtolower(trim((string) $lang));
        if ($lang !== '') {
            return $lang === 'en' || str_starts_with($lang, 'en-') || str_starts_with($lang, 'en_');
        }
        $common = array_flip(['the', 'and', 'of', 'to', 'is', 'in', 'that', 'for', 'with', 'are']);
        $hits = 0;
        foreach (array_slice(self::words($text), 0, 200) as $word) {
            $hits += isset($common[$word]) ? 1 : 0;
        }

        return $hits >= 4;
    }

    /**
     * Flesch Reading Ease for English text: 206.835 - 1.015 x (words / sentences) - 84.6 x (syllables / words).
     * Higher is easier; 60-70 is plain English, below 30 is very hard. Null when there is nothing to measure.
     */
    public static function fleschReadingEase(string $text): ?int
    {
        $words = self::words($text);
        if ($words === []) {
            return null;
        }
        $sentences = max(1, (int) preg_match_all('/[.!?]+(\s|$)/u', $text.' '));
        $syllables = 0;
        foreach ($words as $word) {
            $syllables += self::syllables($word);
        }
        $score = 206.835 - 1.015 * (count($words) / $sentences) - 84.6 * ($syllables / count($words));

        return (int) round(max(-100.0, min(150.0, $score)));
    }

    /** Heuristic English syllable count: groups of vowels, minus a silent final "e". Never below 1. */
    public static function syllables(string $word): int
    {
        $word = preg_replace('/[^a-z]/', '', strtolower($word)) ?? '';
        if ($word === '') {
            return 1;
        }
        $count = (int) preg_match_all('/[aeiouy]+/', $word);
        if ($count > 1 && preg_match('/[^aeiouy]e$/', $word) && ! preg_match('/le$/', $word)) {
            $count--;
        }

        return max(1, $count);
    }
}
