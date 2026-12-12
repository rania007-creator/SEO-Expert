<?php

declare(strict_types=1);

namespace App\Services\Content;

/** Keyword matching used by the on-page rules and the page checklist. */
final class Keywords
{
    /** The keyword as stored: one line, collapsed spaces, at most 120 characters. */
    public static function clean(?string $keyword): ?string
    {
        $keyword = trim((string) preg_replace('/\s+/u', ' ', (string) $keyword));

        return $keyword === '' ? null : mb_substr($keyword, 0, 120);
    }

    /** Whether every word of the keyword appears in the text (any order, case-insensitive). */
    public static function appearsIn(string $keyword, ?string $text): bool
    {
        $needles = array_unique(TextMetrics::words($keyword));
        if ($needles === [] || $text === null || $text === '') {
            return false;
        }
        $haystack = array_flip(TextMetrics::words($text));
        foreach ($needles as $needle) {
            if (! isset($haystack[$needle])) {
                return false;
            }
        }

        return true;
    }

    /** Whether the keyword appears in a URL (its words may be separated by - _ / or spaces). */
    public static function appearsInUrl(string $keyword, string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return self::appearsIn($keyword, str_replace(['-', '_', '/', '.', '+', '%20'], ' ', rawurldecode($path)));
    }

    /**
     * The keyword a page is about: its own setting, otherwise the first project keyword that is part of the page address
     * (a page whose URL contains the keyword was evidently written for it).
     *
     * @param  list<string>  $projectKeywords
     */
    public static function forPage(?string $pageKeyword, string $url, array $projectKeywords): ?string
    {
        $own = self::clean($pageKeyword);
        if ($own !== null) {
            return $own;
        }
        foreach ($projectKeywords as $keyword) {
            if (self::appearsInUrl($keyword, $url)) {
                return $keyword;
            }
        }

        return null;
    }

    /** The project's target keywords from the settings. @return list<string> */
    public static function projectKeywords(?array $settings): array
    {
        $list = [];
        foreach ((array) ($settings['target_keywords'] ?? []) as $keyword) {
            $clean = is_string($keyword) ? self::clean($keyword) : null;
            if ($clean !== null) {
                $list[] = $clean;
            }
        }

        return array_values(array_unique($list));
    }
}
