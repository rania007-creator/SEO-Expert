<?php

declare(strict_types=1);

namespace App\Enums;

enum CrawlTrigger: string
{
    case Manual = 'manual';
    case Scheduled = 'scheduled';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
