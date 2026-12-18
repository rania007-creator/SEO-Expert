<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A project alert (Module 11). One cause = one alert: repeats raise `occurrences` instead of new rows. Lifecycle open → acknowledged → resolved;
 * written only by AlertService.
 *
 * @property int $id
 * @property int $project_id
 * @property AlertType $type
 * @property AlertSeverity $severity
 * @property string $title
 * @property string $message
 * @property array<string, mixed>|null $data
 * @property string $fingerprint
 * @property string $status open|acknowledged|resolved
 * @property Carbon $first_triggered_at
 * @property Carbon $last_triggered_at
 * @property int $occurrences
 * @property int|null $acknowledged_by
 * @property Carbon|null $acknowledged_at
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property bool $auto_resolved
 */
class Alert extends Model
{
    public const STATUSES = ['open', 'acknowledged', 'resolved'];

    /** Status, people and times are set by AlertService only. */
    protected $guarded = ['id', 'status', 'acknowledged_by', 'acknowledged_at', 'resolved_by', 'resolved_at', 'auto_resolved'];

    protected function casts(): array
    {
        return [
            'type' => AlertType::class, 'severity' => AlertSeverity::class, 'data' => 'array', 'auto_resolved' => 'boolean',
            'first_triggered_at' => 'datetime', 'last_triggered_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isOpen(): bool
    {
        return $this->status !== 'resolved';
    }
}
