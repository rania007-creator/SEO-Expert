<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Module 10: one change sent to (or refused by) a connected website, with the value it had before. Values come from the website: views escape them.
 *
 * @property int $id
 * @property int $project_id
 * @property int $action_id
 * @property int|null $action_run_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $provider
 * @property string $status
 * @property array{type?: string, id?: int|string, url?: string}|null $resource
 * @property string|null $field
 * @property string|null $previous_value
 * @property string|null $applied_value
 * @property string|null $display_before
 * @property string|null $display_after
 * @property string|null $error
 * @property string|null $request_summary
 * @property string $idempotency_key
 * @property Carbon|null $created_at
 */
class WebsiteChangeLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resource' => 'array'];
    }

    /** @return BelongsTo<Action, $this> */
    public function action(): BelongsTo
    {
        return $this->belongsTo(Action::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
