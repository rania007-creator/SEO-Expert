<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One day of monitoring figures for a project (Module 11). Null means "no data for that day", never zero.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $date
 * @property int|null $clicks
 * @property int|null $impressions
 * @property float|null $ctr
 * @property float|null $avg_position
 * @property int|null $organic_users
 * @property int|null $sessions
 * @property int|null $health_score
 * @property int|null $errors_404
 * @property int|null $errors_5xx
 * @property int|null $issues_open
 * @property int $actions_completed
 * @property int|null $crawl_id
 */
class MetricSnapshot extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'ctr' => 'float', 'avg_position' => 'float'];
    }
}
