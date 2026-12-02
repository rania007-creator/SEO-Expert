<?php

declare(strict_types=1);

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case SeoManager = 'seo_manager';
    case Editor = 'editor';
    case Viewer = 'viewer';

    public function level(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::SeoManager => 3,
            self::Editor => 2,
            self::Viewer => 1,
        };
    }

    public function atLeast(self $other): bool
    {
        return $this->level() >= $other->level();
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Account Owner',
            self::SeoManager => 'SEO Manager',
            self::Editor => 'Editor',
            self::Viewer => 'Viewer',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
