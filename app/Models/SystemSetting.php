<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Override of one whitelisted setting (see config('seo.admin_settings')). Secrets are not stored (decision D3). */
class SystemSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_secret' => 'boolean'];
    }
}
