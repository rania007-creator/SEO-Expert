<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A keyword a competitor ranks for and the project does not (Module 7). Status survives re-analysis.
 *
 * @property int $id
 * @property int $project_id
 * @property string $keyword
 * @property string $normalized
 * @property string|null $intent
 * @property int|null $volume
 * @property int|null $difficulty
 * @property string|null $cluster
 * @property float|null $our_position
 * @property list<array{id: int, position: float|null}> $competitors
 * @property int $score
 * @property string $status
 * @property Carbon|null $detected_at
 */
class KeywordGap extends Model
{
    public const STATUSES = ['open', 'planned', 'dismissed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['competitors' => 'array', 'our_position' => 'float', 'detected_at' => 'datetime'];
    }
}
