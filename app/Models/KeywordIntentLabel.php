<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The rule-based and the AI search-intent label of one keyword, and the person's final choice (guide M8.9). */
class KeywordIntentLabel extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Keyword, $this> */
    public function keyword(): BelongsTo
    {
        return $this->belongsTo(Keyword::class);
    }
}
