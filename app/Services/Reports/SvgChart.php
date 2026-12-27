<?php

declare(strict_types=1);

namespace App\Services\Reports;

/**
 * Small server-side SVG charts for the PDF reports (guide M12.5: no headless browser, no JavaScript). The output is a complete SVG document;
 * every label is escaped. dataUri() embeds it as an <img> source, which DomPDF renders through php-svg-lib.
 */
final class SvgChart
{
    private const FONT = 'DejaVu Sans, sans-serif';

    /**
     * A line chart. Null values are gaps (a day without data), never zeros.
     *
     * @param  list<string>  $labels
     * @param  list<int|float|null>  $values
     */
    public static function line(array $labels, array $values, string $colour = '#2F6FED', int $width = 640, int $height = 200, bool $invert = false): string
    {
        $pad = ['l' => 44, 'r' => 12, 't' => 12, 'b' => 26];
        $w = $width - $pad['l'] - $pad['r'];
        $h = $height - $pad['t'] - $pad['b'];
        $known = array_values(array_filter($values, fn ($v) => $v !== null && is_finite((float) $v)));
        $min = $known === [] ? 0.0 : (float) min($known);
        $max = $known === [] ? 1.0 : (float) max($known);
        if (! $invert) {
            $min = min(0.0, $min);
        }
        if ($max - $min < 1e-9) {
            $max = $min + 1;
        }
        $n = max(1, count($values) - 1);
        $x = fn (int $i) => $pad['l'] + $w * ($i / $n);
        $y = fn (float $v) => $invert ? $pad['t'] + $h * (($v - $min) / ($max - $min)) : $pad['t'] + $h * (1 - ($v - $min) / ($max - $min));

        $paths = [];
        $current = [];
        foreach ($values as $i => $v) {
            if ($v === null || ! is_finite((float) $v)) {
                if (count($current) > 0) {
                    $paths[] = $current;
                }
                $current = [];

                continue;
            }
            $current[] = sprintf('%.1f,%.1f', $x($i), $y((float) $v));
        }
        if (count($current) > 0) {
            $paths[] = $current;
        }

        $svg = self::open($width, $height);
        foreach ([0, 0.5, 1] as $f) {
            $gy = $pad['t'] + $h * $f;
            $value = $invert ? $min + ($max - $min) * $f : $max - ($max - $min) * $f;
            $svg .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#DDE3EE" stroke-width="1"/>', $pad['l'], $gy, $pad['l'] + $w, $gy);
            $svg .= sprintf('<text x="%d" y="%.1f" font-size="9" fill="#6B7894" text-anchor="end">%s</text>', $pad['l'] - 6, $gy + 3, self::e(self::short($value)));
        }
        foreach ($paths as $points) {
            $svg .= count($points) === 1
                ? sprintf('<circle cx="%s" cy="%s" r="2" fill="%s"/>', ...[...explode(',', $points[0]), self::e($colour)])
                : sprintf('<polyline fill="none" stroke="%s" stroke-width="2" points="%s"/>', self::e($colour), implode(' ', $points));
        }
        $count = count($labels);
        foreach ($count > 0 ? array_unique([0, intdiv($count - 1, 2), $count - 1]) : [] as $i) {
            $svg .= sprintf('<text x="%.1f" y="%d" font-size="9" fill="#6B7894" text-anchor="middle">%s</text>', $x($i), $height - 8, self::e((string) $labels[$i]));
        }

        return $svg.'</svg>';
    }

    /**
     * A horizontal-label bar chart.
     *
     * @param  list<string>  $labels
     * @param  list<int|float|null>  $values
     */
    public static function bars(array $labels, array $values, string $colour = '#2F6FED', int $width = 640, int $height = 200): string
    {
        $pad = ['l' => 12, 'r' => 12, 't' => 16, 'b' => 26];
        $w = $width - $pad['l'] - $pad['r'];
        $h = $height - $pad['t'] - $pad['b'];
        $nums = array_map(fn ($v) => $v !== null && is_finite((float) $v) ? max(0.0, (float) $v) : 0.0, $values);
        $max = max([1.0, ...$nums]);
        $n = max(1, count($nums));
        $slot = $w / $n;
        $svg = self::open($width, $height);
        foreach ($nums as $i => $v) {
            $bh = $h * ($v / $max);
            $bx = $pad['l'] + $slot * $i + $slot * 0.15;
            $svg .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="%s" rx="2"/>', $bx, $pad['t'] + $h - $bh, $slot * 0.7, $bh, self::e($colour));
            $svg .= sprintf('<text x="%.1f" y="%.1f" font-size="9" fill="#1F2A44" text-anchor="middle">%s</text>', $bx + $slot * 0.35, $pad['t'] + $h - $bh - 3, self::e(self::short($v)));
            $svg .= sprintf('<text x="%.1f" y="%d" font-size="9" fill="#6B7894" text-anchor="middle">%s</text>', $bx + $slot * 0.35, $height - 8, self::e((string) ($labels[$i] ?? '')));
        }

        return $svg.'</svg>';
    }

    public static function dataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private static function open(int $width, int $height): string
    {
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" font-family="%s">', $width, $height, $width, $height, self::FONT);
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function short(float $v): string
    {
        return match (true) {
            abs($v) >= 1_000_000 => round($v / 1_000_000, 1).'M',
            abs($v) >= 10_000 => round($v / 1000).'k',
            abs($v) >= 1000 => round($v / 1000, 1).'k',
            abs($v - round($v)) < 0.05 => (string) (int) round($v),
            default => (string) round($v, 1),
        };
    }
}
