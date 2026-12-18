<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One request to the AI provider, kept for metering only (no prompt text, no key). */
class AiRequest extends Model
{
    protected $guarded = [];
}
