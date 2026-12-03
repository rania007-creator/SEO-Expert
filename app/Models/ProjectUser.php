<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property Role $role
 * @property int|null $invited_by
 */
class ProjectUser extends Pivot
{
    protected $table = 'project_users';

    public $incrementing = true;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['role' => Role::class];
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
