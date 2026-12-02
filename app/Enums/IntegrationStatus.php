<?php

declare(strict_types=1);

namespace App\Enums;

enum IntegrationStatus: string
{
    case Connected = 'connected';
    case Error = 'error';
    case Revoked = 'revoked';
    case Disconnected = 'disconnected';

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
