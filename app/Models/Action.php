<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use Database\Factories\ActionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One change that may be applied to a website (guide M9.1). `status` is changed only by ActionWorkflow. Text columns can hold AI output and
 * text taken from crawled pages: views must escape it.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $recommendation_id
 * @property ActionType $type
 * @property string $risk_level
 * @property ActionStatus $status
 * @property string $priority
 * @property string $title
 * @property string|null $target_ref
 * @property string|null $current_value
 * @property string|null $proposed_value
 * @property string|null $edited_value
 * @property bool $is_ai
 * @property int|null $assigned_to
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $approved_value_hash
 * @property Carbon|null $scheduled_for
 * @property Carbon|null $confirmed_high_risk_at
 * @property int $attempts
 * @property bool $current_known
 * @property string|null $value_source
 * @property string|null $value_note
 * @property Carbon|null $confirmation_expires_at
 * @property string|null $confirmation_hash
 * @property int|null $confirmation_user_id
 * @property string|null $last_error
 * @property string|null $execution_message
 * @property-read Project $project
 * @property Carbon|null $confirmation_expires_at
 * @property string|null $confirmation_hash
 * @property int|null $confirmation_user_id
 * @property string|null $last_error
 * @property string|null $execution_message
 * @property-read Project $project
 * @property string|null $verification_status
 * @property Carbon|null $verified_at
 * @property Carbon|null $completed_at
 */
class Action extends Model
{
    /** @use HasFactory<ActionFactory> */
    use HasFactory;

    protected $guarded = ['id', 'status', 'risk_level', 'approved_by', 'approved_at', 'approved_value_hash', 'confirmed_high_risk_at', 'confirmed_by', 'lock_token'];

    protected function casts(): array
    {
        return [
            'type' => ActionType::class, 'status' => ActionStatus::class, 'evidence' => 'array', 'is_ai' => 'boolean', 'current_known' => 'boolean',
            'approved_at' => 'datetime', 'scheduled_for' => 'datetime', 'confirmed_high_risk_at' => 'datetime', 'confirmation_expires_at' => 'datetime',
            'verified_at' => 'datetime', 'detected_at' => 'datetime', 'recommended_at' => 'datetime', 'executed_at' => 'datetime', 'completed_at' => 'datetime', 'rolled_back_at' => 'datetime',
        ];
    }

    /** @var list<string> */
    protected $hidden = ['confirmation_hash', 'lock_token'];

    /** @return BelongsTo<Project, $this> */
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(ActionStatusHistory::class)->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ActionComment::class)->orderBy('id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ActionRun::class)->orderBy('id');
    }

    /** The value that will be applied: the person's edit when there is one, otherwise the original proposal. */
    public function effectiveValue(): ?string
    {
        return $this->edited_value ?? $this->proposed_value;
    }

    public function isManual(): bool
    {
        return $this->type === ActionType::ManualTask;
    }

    public static function hashValue(?string $value): string
    {
        return sha1((string) $value);
    }
}
