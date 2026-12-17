<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/**
 * Parses the keyword import (M6.2): one keyword per line, "keyword, optional URL, optional tags separated by semicolons"; a header line
 * starting with "keyword" is skipped. Size and row caps come from config. Duplicates inside the file are merged, rows that are empty,
 * too long or carry a non-http(s) URL are counted as invalid, nothing is executed or evaluated.
 */
final class CsvKeywordParser
{
    /**
     * @return array{rows: list<array{keyword: string, url: string|null, tags: list<string>}>, duplicates: int, invalid: int, total: int}
     *
     * @throws \InvalidArgumentException when the text is empty or over the caps
     */
    public static function parse(string $text): array
    {
        if (strlen($text) > (int) config('seo.keywords.import_max_kb') * 1024) {
            throw new \InvalidArgumentException(__('The file is larger than :n MB.', ['n' => 1]));
        }
        $text = mb_scrub(preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text, 'UTF-8');
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: []), fn ($l) => $l !== ''));
        if ($lines !== [] && preg_match('/^"?keyword"?\s*(,|$)/i', $lines[0])) {
            array_shift($lines);
        }
        if ($lines === []) {
            throw new \InvalidArgumentException(__('Add at least one keyword (one per line: keyword, optional URL, optional tags).'));
        }
        if (count($lines) > (int) config('seo.keywords.import_max_rows')) {
            throw new \InvalidArgumentException(__('At most :n rows can be imported at once.', ['n' => number_format((int) config('seo.keywords.import_max_rows'))]));
        }

        $rows = [];
        $seen = [];
        $duplicates = $invalid = 0;
        foreach ($lines as $line) {
            $cells = array_map('trim', str_getcsv($line, ',', '"', ''));
            $keyword = KeywordManager::clean($cells[0]);
            $url = trim($cells[1] ?? '');
            if ($keyword === '' || mb_strlen($keyword) > 255 || mb_strlen($cells[0]) > 400
                || ($url !== '' && (! preg_match('#^https?://[^\s]+\.[^\s]+$#i', $url) || strlen($url) > 2048))) {
                $invalid++;

                continue;
            }
            $key = KeywordManager::normalize($keyword);
            if (isset($seen[$key])) {
                $duplicates++;
                $rows[$seen[$key]]['tags'] = KeywordManager::tags(array_merge($rows[$seen[$key]]['tags'], explode(';', (string) ($cells[2] ?? ''))));
                $rows[$seen[$key]]['url'] ??= $url ?: null;

                continue;
            }
            $seen[$key] = count($rows);
            $rows[] = ['keyword' => $keyword, 'url' => $url ?: null, 'tags' => KeywordManager::tags(explode(';', (string) ($cells[2] ?? '')))];
        }

        return ['rows' => $rows, 'duplicates' => $duplicates, 'invalid' => $invalid, 'total' => count($lines)];
    }
}
