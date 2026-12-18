<?php

declare(strict_types=1);

namespace App\Enums;

enum SettingType: string
{
    case Int = 'int';
    case Bool = 'bool';
    case String = 'string';
    case Enum = 'enum';
}
