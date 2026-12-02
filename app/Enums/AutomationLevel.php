<?php

declare(strict_types=1);

namespace App\Enums;

enum AutomationLevel: string
{
    case Manual = 'manual';
    case Assisted = 'assisted';
    case AutoExecutable = 'auto_executable';

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
