<?php

declare(strict_types=1);

namespace App\Support;

/** The rules every CSV export of the application follows (crawled text is untrusted). */
final class Csv
{
    /** @param resource $out */
    public static function bom($out): void
    {
        fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel reads non-ASCII text correctly
    }

    /**
     * Comma separated, CRLF line ends and no escape character (a backslash is just text).
     *
     * @param  resource  $out
     * @param  list<string>  $cells
     */
    public static function row($out, array $cells): void
    {
        fputcsv($out, $cells, ',', '"', '', "\r\n");
    }

    /**
     * One cell: one line, and a text that starts with = + - @ is neutralised so Excel does not run it as a formula.
     * $type: text | number | bool
     */
    public static function cell(mixed $value, string $type = 'text'): string
    {
        if ($type === 'bool') {
            return $value ? 'Yes' : 'No';
        }
        if ($value === null || $value === '') {
            return '';
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));
        if ($type === 'text' && preg_match('/^[=+\-@\t\r]/', $text)) {
            return "'".$text;
        }

        return $text;
    }
}
