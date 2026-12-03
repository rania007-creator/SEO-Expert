<?php

declare(strict_types=1);

namespace App\Enums;

enum CrawlStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    /** Badge colour used by the UI. */
    public function color(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Running => 'info',
            self::Queued => 'neutral',
            self::Failed => 'danger',
            self::Cancelled => 'warning',
        };
    }

    /** Queued or running: such a crawl holds the per-project lock. */
    public function isActive(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }

    public function isFinished(): bool
    {
        return ! $this->isActive();
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
