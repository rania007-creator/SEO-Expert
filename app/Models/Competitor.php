<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A competitor website of a project (Module 7). name, domain and note may contain competitor-controlled text: never trusted.
 *
 * @property int $id
 * @property int $project_id
 * @property string $domain
 * @property string $name
 * @property string $source
 * @property string $status
 * @property string $crawl_status
 * @property Carbon|null $last_crawled_at
 * @property int $pages_found
 * @property int|null $keywords_found
 * @property int|null $shared_keywords
 * @property float|null $avg_position
 * @property Carbon|null $keywords_fetched_at
 * @property string|null $note
 * @property list<string>|null $topics
 */
class Competitor extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_crawled_at' => 'datetime', 'keywords_fetched_at' => 'datetime', 'topics' => 'array', 'avg_position' => 'float'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<CompetitorPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(CompetitorPage::class);
    }

    /** @return HasMany<CompetitorKeyword, $this> */
    public function keywords(): HasMany
    {
        return $this->hasMany(CompetitorKeyword::class);
    }
}
