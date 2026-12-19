<?php

declare(strict_types=1);

namespace App\Services\Execution;

/**
 * The exact change an action makes on the website, worked out by reading only. `before` and `after` are the raw field values (a whole page
 * body for content edits); `displayBefore` / `displayAfter` are short excerpts for people.
 */
final class PlannedChange
{
    /** @param array{type: string, id: int|string, url: string} $resource */
    public function __construct(
        public readonly array $resource,
        public readonly string $field,
        public readonly ?string $before,
        public readonly ?string $after,
        public readonly string $displayBefore,
        public readonly string $displayAfter,
    ) {}

    public function alreadyApplied(): bool
    {
        return $this->before === $this->after;
    }
}
