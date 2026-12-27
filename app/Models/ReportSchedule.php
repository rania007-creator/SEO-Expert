<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A recurring report of one project (Module 12, guide M12.6): weekly on a weekday or monthly on day 1–28, at a UTC time.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id
 * @property string $title
 * @property string $frequency weekly | monthly
 * @property string $day monday..sunday | 1..28
 * @property string $time HH:MM (UTC)
 * @property list<string> $sections
 * @property list<int> $recipients
 * @property bool $active
 * @property Carbon|null $next_run_at
 * @property Carbon|null $last_run_at
 */
class ReportSchedule extends Model
{
    public const FREQUENCIES = ['weekly', 'monthly'];

    public const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sections' => 'array', 'recipients' => 'array', 'active' => 'boolean', 'next_run_at' => 'datetime', 'last_run_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
