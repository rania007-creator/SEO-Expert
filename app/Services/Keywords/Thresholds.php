<?php

declare(strict_types=1);

namespace App\Services\Keywords;

/** The detector thresholds, read from config('seo.keywords') once so unit tests can build them from plain arrays. */
final class Thresholds
{
    /** @param array<string, mixed> $values */
    public function __construct(private array $values) {}

    public static function fromConfig(): self
    {
        return new self((array) config('seo.keywords'));
    }

    public function float(string $key): float
    {
        return (float) ($this->values[$key] ?? 0);
    }

    public function int(string $key): int
    {
        return (int) ($this->values[$key] ?? 0);
    }
}
