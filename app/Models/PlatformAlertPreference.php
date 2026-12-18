<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlatformAlertType;
use Illuminate\Database\Eloquent\Model;

class PlatformAlertPreference extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => PlatformAlertType::class, 'email_enabled' => 'boolean', 'in_app_enabled' => 'boolean'];
    }
}
