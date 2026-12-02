<?php

declare(strict_types=1);

namespace App\Enums;

enum BusinessType: string
{
    case Blog = 'blog';
    case Business = 'business';
    case Ecommerce = 'ecommerce';
    case LocalBusiness = 'local_business';
    case Saas = 'saas';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Blog => 'Blog',
            self::Business => 'Business website',
            self::Ecommerce => 'E-commerce',
            self::LocalBusiness => 'Local business',
            self::Saas => 'SaaS',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
