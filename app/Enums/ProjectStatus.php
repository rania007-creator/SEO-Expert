<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectStatus: string
{
    case Active = 'active';
    /** Verification was lost (token disappeared); crawls and executions are blocked. */
    case Unverified = 'unverified';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
