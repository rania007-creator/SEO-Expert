<?php

declare(strict_types=1);

namespace App\Enums;

enum VerificationMethod: string
{
    case MetaTag = 'meta_tag';
    case File = 'file';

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
