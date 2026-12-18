<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only record of every status change of an action.
 *
 * @property string|null $title only present on the activity-feed query, which joins the action's title
 */
class ActionStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'action_status_history';

    protected $guarded = [];

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('Action history rows are append-only.');
        }

        return parent::save($options);
    }

    public function delete(): never
    {
        throw new LogicException('Action history rows are append-only.');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
