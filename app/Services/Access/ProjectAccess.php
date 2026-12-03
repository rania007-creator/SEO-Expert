<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use InvalidArgumentException;

/**
 * Single place that answers "what may this user do in this project?".
 * The role is always read from the database (never cached in the session),
 * so removed members lose access immediately.
 */
class ProjectAccess
{
    /** ability => minimum role (see guide section 6.1) */
    public const ABILITIES = [
        'view' => Role::Viewer,
        'edit' => Role::Editor,
        'manage' => Role::SeoManager,
        'approve' => Role::SeoManager,
        'administer' => Role::Owner,
        'manageMembers' => Role::Owner,
        'viewAuditLog' => Role::Owner,
    ];

    public function role(User $user, Project $project): ?Role
    {
        $role = ProjectUser::query()
            ->where('project_id', $project->getKey())
            ->where('user_id', $user->getKey())
            ->value('role');

        return $role instanceof Role ? $role : ($role ? Role::from($role) : null);
    }

    public function isMember(User $user, Project $project): bool
    {
        return $this->role($user, $project) !== null;
    }

    public function can(User $user, Project $project, string $ability): bool
    {
        $minimum = self::ABILITIES[$ability] ?? throw new InvalidArgumentException("Unknown project ability [$ability].");
        $role = $this->role($user, $project);

        return $role !== null && $role->atLeast($minimum);
    }

    public function ownerCount(Project $project): int
    {
        return ProjectUser::query()->where('project_id', $project->getKey())->where('role', Role::Owner->value)->count();
    }
}
