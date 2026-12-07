<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Health score of one crawl: overall plus one value per issue group. A group without data is null ("not available").
 *
 * @property int $id
 * @property int $crawl_id
 * @property int $project_id
 * @property int|null $overall
 * @property int|null $technical
 * @property int|null $on_page
 * @property int|null $content
 * @property int|null $performance
 * @property int|null $authority
 * @property array<string, mixed>|null $counts
 */
class CrawlScore extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['counts' => 'array'];
    }

    /** @return BelongsTo<Crawl, $this> */
    public function crawl(): BelongsTo
    {
        return $this->belongsTo(Crawl::class);
    }

    /** Tone used by gauges and badges: >= 80 good, >= 50 needs work, below that poor. */
    public static function tone(?int $score): string
    {
        return match (true) {
            $score === null => 'neutral',
            $score >= 80 => 'success',
            $score >= 50 => 'warning',
            default => 'danger',
        };
    }
}
