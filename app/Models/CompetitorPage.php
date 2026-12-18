<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One public page of a competitor: title, headings, a 500-character summary, word count and topic terms. Never the whole body (guide M7.3).
 * All text comes from another website and is untrusted.
 *
 * @property int $id
 * @property int $competitor_id
 * @property string $url
 * @property string|null $title
 * @property list<array{level: int, text: string}>|null $headings
 * @property string|null $summary
 * @property int $word_count
 * @property array<string, float>|null $topics
 * @property list<string>|null $schema_types
 * @property int $internal_links
 */
class CompetitorPage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['headings' => 'array', 'topics' => 'array', 'schema_types' => 'array', 'fetched_at' => 'datetime'];
    }

    /** @return BelongsTo<Competitor, $this> */
    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }
}
