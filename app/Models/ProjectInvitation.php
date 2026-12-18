<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Role;
use App\Support\Clock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property string $email
 * @property Role $role
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 * @property int|null $invited_by
 */
class ProjectInvitation extends Model
{
    public const VALID_DAYS = 7;

    protected $guarded = [];

    /** The unhashed token, set only on the instance that has just issued it (never stored, never serialized). */
    public ?string $plainToken = null;

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public static function hashToken(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function scopePending($query)
    {
        return $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', Clock::now());
    }
}
