<?php

declare(strict_types=1);

namespace App\Services\Content;

/**
 * MinHash fingerprint of a text for near-duplicate detection.
 *
 * The text becomes a set of overlapping word shingles; the signature keeps, for each of SIGNATURE_SIZE hash functions, the
 * smallest hash seen. The share of equal positions of two signatures estimates the Jaccard similarity of the shingle sets.
 * LSH banding (BANDS bands of ROWS values) finds candidate pairs without comparing every page with every other page.
 */
final class MinHash
{
    public const SIGNATURE_SIZE = 64;

    public const BANDS = 16;

    public const ROWS = 4;      // BANDS x ROWS = SIGNATURE_SIZE

    public const SHINGLE_WORDS = 5;

    private const PRIME = 2147483647;   // 2^31 - 1

    /** @var array{0: list<int>, 1: list<int>}|null */
    private static ?array $coefficients = null;

    /** @return list<int>|null null when the text has no words */
    public static function signature(string $text): ?array
    {
        $words = TextMetrics::words($text);
        if ($words === []) {
            return null;
        }

        $shingles = [];
        $size = self::SHINGLE_WORDS;
        if (count($words) < $size) {
            $shingles[crc32(implode(' ', $words))] = true;
        } else {
            for ($i = 0, $last = count($words) - $size; $i <= $last; $i++) {
                $shingles[crc32(implode(' ', array_slice($words, $i, $size)))] = true;
            }
        }

        [$a, $b] = self::coefficients();
        $signature = array_fill(0, self::SIGNATURE_SIZE, PHP_INT_MAX);
        foreach (array_keys($shingles) as $x) {
            $x %= self::PRIME;
            for ($i = 0; $i < self::SIGNATURE_SIZE; $i++) {
                $h = ($a[$i] * $x + $b[$i]) % self::PRIME;
                if ($h < $signature[$i]) {
                    $signature[$i] = $h;
                }
            }
        }

        return $signature;
    }

    /**
     * Estimated Jaccard similarity (0-1) of two signatures. Two empty signatures count as not similar.
     *
     * @param  list<int>|null  $a
     * @param  list<int>|null  $b
     */
    public static function similarity(?array $a, ?array $b): float
    {
        if ($a === null || $b === null || $a === [] || count($a) !== count($b)) {
            return 0.0;
        }
        $same = 0;
        foreach ($a as $i => $value) {
            $same += $value === $b[$i] ? 1 : 0;
        }

        return $same / count($a);
    }

    /**
     * The LSH bucket keys of a signature: pages that share any key are candidates for a full comparison.
     *
     * @param  list<int>  $signature
     * @return list<string>
     */
    public static function bandKeys(array $signature): array
    {
        $keys = [];
        for ($band = 0; $band < self::BANDS; $band++) {
            $keys[] = $band.':'.crc32(implode(',', array_slice($signature, $band * self::ROWS, self::ROWS)));
        }

        return $keys;
    }

    /** Fixed (seeded) hash coefficients, so signatures are identical across runs and servers. @return array{0: list<int>, 1: list<int>} */
    private static function coefficients(): array
    {
        if (self::$coefficients !== null) {
            return self::$coefficients;
        }
        $a = [];
        $b = [];
        $state = 123456789;
        $next = function () use (&$state): int {
            $state = ($state * 1103515245 + 12345) % 2147483648;

            return $state;
        };
        for ($i = 0; $i < self::SIGNATURE_SIZE; $i++) {
            $a[] = 1 + $next() % (self::PRIME - 1);
            $b[] = $next() % self::PRIME;
        }

        return self::$coefficients = [$a, $b];
    }
}
