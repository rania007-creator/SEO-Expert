<?php

declare(strict_types=1);

namespace App\Enums;

enum IssueGroup: string
{
    case Technical = 'technical';
    case OnPage = 'on_page';
    case Content = 'content';
    case Performance = 'performance';
    case Authority = 'authority';

    public function label(): string
    {
        return $this === self::OnPage ? 'On-Page' : ucfirst($this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
