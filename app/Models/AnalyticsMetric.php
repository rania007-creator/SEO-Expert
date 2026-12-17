<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One imported Google Analytics 4 row of organic traffic. `kind` is total (one row per day), landing, source or channel;
 * `dimension` is the landing page, source / medium or channel name ('' for total).
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $date
 * @property string $kind
 * @property string $dimension
 * @property string $dimension_hash
 * @property int $sessions
 * @property int $users
 * @property int $engaged_sessions
 * @property float $engagement_rate
 * @property int $conversions
 */
class AnalyticsMetric extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'engagement_rate' => 'float'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
