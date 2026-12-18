<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A keyword a competitor ranks for, as reported by the connected keyword-data provider (never estimated).
 *
 * @property int $id
 * @property int $competitor_id
 * @property string $keyword
 * @property string $normalized
 * @property float|null $position
 * @property int|null $volume
 * @property string|null $url
 */
class CompetitorKeyword extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['position' => 'float', 'fetched_at' => 'datetime'];
    }

    /** @return BelongsTo<Competitor, $this> */
    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}
