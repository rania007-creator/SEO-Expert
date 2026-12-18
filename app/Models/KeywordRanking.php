<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One day of one tracked keyword (guide M6.3), derived from search_metrics by RankingSnapshotService.
 *
 * @property int $id
 * @property int $keyword_id
 * @property int $project_id
 * @property Carbon $date
 * @property float $position
 * @property int $clicks
 * @property int $impressions
 * @property float $ctr
 * @property string|null $url
 */
class KeywordRanking extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'position' => 'float', 'ctr' => 'float'];
    }

    /** @return BelongsTo<Keyword, $this> */
    public function keyword(): BelongsTo
    {
        return $this->belongsTo(Keyword::class);
    }
}
