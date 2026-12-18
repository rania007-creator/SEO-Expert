<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SearchIntent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A keyword of one project (Module 6). The text comes from users, imports and Google: untrusted, always escaped on output.
 * Current/previous figures are 28-day windows derived from search_metrics; volume and difficulty only come from a keyword-data provider.
 *
 * @property int $id
 * @property int $project_id
 * @property string $keyword
 * @property string $normalized
 * @property string|null $intent
 * @property bool $intent_manual
 * @property int|null $volume
 * @property int|null $difficulty
 * @property Carbon|null $provider_checked_at
 * @property string $source
 * @property string|null $target_url
 * @property bool $is_tracked
 * @property list<string>|null $tags
 * @property float|null $current_position
 * @property float|null $previous_position
 * @property int $current_clicks
 * @property int $current_impressions
 * @property int $previous_clicks
 * @property int $previous_impressions
 * @property string|null $best_url
 * @property Carbon|null $last_seen_at
 */
class Keyword extends Model
{
    public const SOURCES = ['gsc', 'manual', 'import'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'intent_manual' => 'boolean', 'is_tracked' => 'boolean', 'tags' => 'array',
            'current_position' => 'float', 'previous_position' => 'float',
            'provider_checked_at' => 'datetime', 'last_seen_at' => 'date',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<KeywordRanking, $this> */
    public function rankings(): HasMany
    {
        return $this->hasMany(KeywordRanking::class);
    }

    /** @return HasMany<Opportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function intentEnum(): ?SearchIntent
    {
        return $this->intent === null ? null : SearchIntent::tryFrom($this->intent);
    }
}
