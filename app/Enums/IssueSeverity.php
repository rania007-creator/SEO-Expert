<?php

declare(strict_types=1);

namespace App\Enums;

enum IssueSeverity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    /** Badge colour used by the UI. */
    public function color(): string
    {
        return match ($this) {
            self::Critical, self::High => 'danger',
            self::Medium => 'warning',
            self::Low => 'info',
            self::Info => 'neutral',
        };
    }

    /** Sort rank: 0 is the most severe. */
    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
