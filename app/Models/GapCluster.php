<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A group of gaps that share topic terms, with a suggested pillar page (guide M7.6).
 *
 * @property int $id
 * @property int $project_id
 * @property string $key
 * @property string $name
 * @property string $pillar
 * @property list<string>|null $terms
 */
class GapCluster extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['terms' => 'array'];
    }
}
