<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformProblemStatus: string
{
    case Open = 'open';
    case Waiting = 'waiting';
    case Resolved = 'resolved';
}
