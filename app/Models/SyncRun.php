<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One import run of a Google connection.
 *
 * @property int $id
 * @property int $integration_id
 * @property int $project_id
 * @property int|null $requested_by
 * @property string $type
 * @property string $status
 * @property Carbon|null $from_date
 * @property Carbon|null $to_date
 * @property int $chunks_total
 * @property int $chunks_done
 * @property int $rows_search
 * @property int $rows_analytics
 * @property int $rows_imported
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class SyncRun extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const SUCCESS = 'success';

    public const PARTIAL = 'partial';

    public const FAILED = 'failed';

    /** A queued/running run older than this is treated as dead (worker killed), so it never blocks a new sync forever. */
    public const STALE_AFTER_MINUTES = 120;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Integration, $this> */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true)
            && $this->created_at !== null && $this->created_at->gt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }
}
