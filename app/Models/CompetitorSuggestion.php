<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A competitor suggested by the keyword-data provider (accept / dismiss). Only exists when a provider is connected.
 *
 * @property int $id
 * @property int $project_id
 * @property string $domain
 * @property string $name
 * @property int|null $shared_keywords
 * @property int|null $overlap
 * @property string $status
 */
class CompetitorSuggestion extends Model
{
    protected $guarded = [];
}
