<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Precomputed dashboard numbers of one project (Module 12, guide M12.2). One row per key; `value` is the JSON the dashboard renders.
 *
 * @property int $id
 * @property int $project_id
 * @property string $key
 * @property array<string, mixed> $value
 * @property Carbon $computed_at
 */
class DashboardSummary extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'array', 'computed_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
