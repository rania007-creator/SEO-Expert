<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A detected, scored SEO opportunity (guide M6.5). Module 8 turns these into recommendations. query/url/evidence contain
 * search-derived text and are untrusted.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $keyword_id
 * @property string $type
 * @property string $subject_hash
 * @property string $query
 * @property string|null $url
 * @property array<string, mixed>|null $metrics
 * @property string $evidence
 * @property string|null $action
 * @property int $gain
 * @property int $score
 * @property string $priority
 * @property string $status
 * @property Carbon|null $detected_at
 */
class Opportunity extends Model
{
    public const TYPES = ['quick_win', 'low_ctr', 'declining', 'rising', 'cannibalization'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['metrics' => 'array', 'detected_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Keyword, $this> */
    public function keyword(): BelongsTo
    {
        return $this->belongsTo(Keyword::class);
    }
}
