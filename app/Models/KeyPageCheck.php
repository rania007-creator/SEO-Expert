<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Last known state of one key page between crawls (Module 11, RecheckKeyPagesJob). `problem` null = fine.
 *
 * @property int $id
 * @property int $project_id
 * @property string $url
 * @property string $url_hash
 * @property int|null $status_code
 * @property string|null $problem
 * @property string|null $previous_problem
 * @property int $clicks_28d
 * @property Carbon|null $problem_since
 * @property Carbon|null $checked_at
 */
class KeyPageCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['problem_since' => 'datetime', 'checked_at' => 'datetime'];
    }
}
