<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One planned or done re-check of an executed change on the live page (Module 11): after a write that could not be proven at once
 * (kind `recheck`), the daily regression guard (`regression`) or a person's "Re-check now" (`manual`).
 *
 * @property int $id
 * @property int $action_run_id
 * @property int $action_id
 * @property string $kind
 * @property Carbon $scheduled_for
 * @property string $status pending|verified|mismatch|unreachable|cancelled
 * @property array<string, mixed>|null $result
 * @property Carbon|null $checked_at
 */
class VerificationCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scheduled_for' => 'datetime', 'checked_at' => 'datetime', 'result' => 'array'];
    }

    /** @param array<string, mixed> $result */
    public function markResult(string $status, array $result): void
    {
        $this->forceFill(['result' => $result, 'checked_at' => now(), 'status' => $status])->save();
    }

    /** @return BelongsTo<Action, $this> */
    public function action(): BelongsTo
    {
        return $this->belongsTo(Action::class);
    }

    /** @return BelongsTo<ActionRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ActionRun::class, 'action_run_id');
    }
}
