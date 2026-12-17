<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One imported Search Console row (one day, query, page, country, device); search-appearance rows have an empty query and page.
 * Written in bulk by GoogleSyncService (upsert); read through SearchExplorer. Text columns come from Google and are untrusted.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $date
 * @property string $query
 * @property string $query_hash
 * @property string $page_url
 * @property string $page_hash
 * @property string $country
 * @property string $device
 * @property string $search_appearance
 * @property int $clicks
 * @property int $impressions
 * @property float $ctr
 * @property float $position
 */
class SearchMetric extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'ctr' => 'float', 'position' => 'float'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
